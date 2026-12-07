<?php
declare(strict_types=1);

namespace App\Scheduling;

use Cake\Database\Connection;
use DomainException;
use RuntimeException;

final class LiveKnockoutStore
{
    public function __construct(private Connection $db)
    {
    }

    public function lockSeason(int $seasonId): ?string
    {
        $row = $this->db->execute(
            'SELECT knockout_schedule_token FROM conventionseasons WHERE id=? FOR UPDATE',
            [$seasonId]
        )->fetch('assoc');
        if (!$row) {
            throw new DomainException('Convention season not found.');
        }

        return $row['knockout_schedule_token'];
    }

    public function assertNoResults(int $seasonId): void
    {
        $found = $this->db->execute(
            'SELECT r.schedulingtiming_id FROM knockout_match_results r
             INNER JOIN schedulingtimings t ON t.id=r.schedulingtiming_id
             WHERE t.conventionseasons_id=? LIMIT 1',
            [$seasonId]
        )->fetch('assoc');
        if ($found) {
            throw new DomainException('Clear all recorded match results before rerunning the schedule.');
        }
    }

    public function clearSeasonResults(int $seasonId): int
    {
        return $this->db->transactional(function () use ($seasonId): int {
            if ($this->lockSeason($seasonId) !== null) {
                throw new DomainException('Scheduling is in progress. Match results cannot be reset yet.');
            }
            $this->db->execute(
                'DELETE m FROM judgeevaluationmarks m JOIN judgeevaluations j ON j.id = m.judgeevaluation_id
                 WHERE j.conventionseason_id = ? AND j.slug LIKE ?',
                [$seasonId, 'knockout-placement-' . $seasonId . '-%']
            );
            $this->db->execute(
                'DELETE FROM judgeevaluations WHERE conventionseason_id = ? AND slug LIKE ?',
                [$seasonId, 'knockout-placement-' . $seasonId . '-%']
            );
            return $this->db->execute(
                'DELETE r FROM knockout_match_results r INNER JOIN schedulingtimings t ON t.id=r.schedulingtiming_id
                 WHERE t.conventionseasons_id=?',
                [$seasonId]
            )->rowCount();
        });
    }

    /**
     * Mark an in-progress schedule under the same row lock used by result writes.
     * A new run can replace an abandoned token only when beginning from scratch.
     */
    public function startScheduling(int $seasonId, ?string $token, bool $restart): string
    {
        return $this->db->transactional(function () use ($seasonId, $token, $restart): string {
            $current = $this->lockSeason($seasonId);
            $this->assertNoResults($seasonId);
            if (!$restart && $current !== null && (!$token || !hash_equals($current, $token))) {
                throw new DomainException('Another schedule run is in progress. Restart the schedule from the beginning.');
            }
            $token = $restart || !$current ? bin2hex(random_bytes(16)) : $current;
            $this->db->execute('UPDATE conventionseasons SET knockout_schedule_token=? WHERE id=?', [$token, $seasonId]);

            return $token;
        });
    }

    public function finishScheduling(int $seasonId, ?string $token): void
    {
        $this->db->transactional(function () use ($seasonId, $token): void {
            $current = $this->lockSeason($seasonId);
            if ($current !== null && (!$token || !hash_equals($current, $token))) {
                throw new DomainException('This schedule run was replaced by another run.');
            }
            if ($current !== null) {
                $this->db->execute('UPDATE conventionseasons SET knockout_schedule_token=NULL WHERE id=?', [$seasonId]);
            }
        });
    }

    public function acquireSchedulerLock(int $seasonId): string
    {
        $database = (string)$this->db->execute('SELECT DATABASE()')->fetchColumn(0);
        $key = 'knockout-' . substr(hash('sha256', $database . ':' . $seasonId), 0, 40);
        if ((int)$this->db->execute('SELECT GET_LOCK(?, 0)', [$key])->fetchColumn(0) !== 1) {
            throw new DomainException('Another scheduling request is running for this convention.');
        }

        return $key;
    }

    public function releaseSchedulerLock(string $key): void
    {
        if ((int)$this->db->execute('SELECT RELEASE_LOCK(?)', [$key])->fetchColumn(0) !== 1) {
            throw new RuntimeException('Could not release the scheduling lock.');
        }
    }

    /** @return array{matches:array<int,array<string,mixed>>,results:array<int,string>} */
    public function load(int $seasonId, int $eventId): array
    {
        $rows = $this->db->execute(
            'SELECT * FROM schedulingtimings WHERE conventionseasons_id=? AND event_id=? AND schedule_category IN (2,3)',
            [$seasonId, $eventId]
        )->fetchAll('assoc');
        $results = [];
        foreach ($this->db->execute(
            'SELECT r.schedulingtiming_id,r.winner_key FROM knockout_match_results r
             INNER JOIN schedulingtimings t ON t.id=r.schedulingtiming_id
             WHERE t.conventionseasons_id=? AND t.event_id=?',
            [$seasonId, $eventId]
        )->fetchAll('assoc') as $result) {
            $results[(int)$result['schedulingtiming_id']] = (string)$result['winner_key'];
        }

        return ['matches' => LiveKnockoutBracket::resolve($rows, $results), 'results' => $results];
    }

    public function saveResult(
        int $seasonId,
        int $eventId,
        int $matchId,
        ?string $winner,
        string $expected,
        int $userId,
        callable $authorize,
        ?callable $recordPlacements = null
    ): void {
        $this->db->transactional(function () use ($seasonId, $eventId, $matchId, $winner, $expected, $userId, $authorize, $recordPlacements): void {
            if ($this->lockSeason($seasonId) !== null) {
                throw new DomainException('Scheduling is in progress. Match results cannot be changed yet.');
            }
            $authorize();
            $draw = $this->load($seasonId, $eventId);
            $this->entrantStudents($seasonId, $eventId, $draw['matches']);
            $match = $draw['matches'][$matchId] ?? null;
            if (!$match || $match['bye']) {
                throw new DomainException('Select a valid non-bye match in this event.');
            }
            $current = $draw['results'][$matchId] ?? '';
            if ($current !== $expected) {
                throw new DomainException('This result changed since the page was loaded. Reload and try again.');
            }
            if ($winner !== null) {
                if (!$match['sides'][0] || !$match['sides'][1]
                    || !in_array($winner, [$match['sides'][0]['key'], $match['sides'][1]['key']], true)) {
                    throw new DomainException('Select one of the two confirmed participants.');
                }
            } elseif ($current === '') {
                throw new DomainException('There is no recorded result to clear.');
            }
            if ($current !== ($winner ?? '')) {
                LiveKnockoutBracket::assertCanChange($matchId, $draw['matches'], $draw['results']);
            }
            if ($winner === null) {
                $this->db->execute('DELETE FROM knockout_match_results WHERE schedulingtiming_id=?', [$matchId]);
            } else {
                $this->db->execute(
                    'INSERT INTO knockout_match_results (schedulingtiming_id,winner_key,recorded_by_user_id,modified)
                     VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE
                     winner_key=VALUES(winner_key),recorded_by_user_id=VALUES(recorded_by_user_id),modified=VALUES(modified)',
                    [$matchId, $winner, $userId]
                );
            }
            if ($recordPlacements !== null) {
                $results = $draw['results'];
                if ($winner === null) {
                    unset($results[$matchId]);
                } else {
                    $results[$matchId] = $winner;
                }
                $rows = array_column($draw['matches'], 'row');
                $recordPlacements(
                    LiveKnockoutBracket::placements($draw['matches']),
                    LiveKnockoutBracket::placements(LiveKnockoutBracket::resolve($rows, $results))
                );
            }
        });
    }

    /**
     * Resolve team membership using the registration that owns the scheduled
     * team, not the student's school: combined teams can include other schools.
     *
     * @param array<int,array<string,mixed>> $matches
     * @return array<string,list<int>>
     */
    public function entrantStudents(int $seasonId, int $eventId, array $matches): array
    {
        $groups = [];
        foreach ($this->db->execute(
            'SELECT r.user_id AS school_id, c.group_name, c.student_id
             FROM crstudentevents c
             INNER JOIN conventionregistrations r ON r.id=c.conventionregistration_id AND r.conventionseason_id=c.conventionseason_id
             WHERE c.conventionseason_id=? AND c.event_id=? AND c.student_id>0',
            [$seasonId, $eventId]
        )->fetchAll('assoc') as $member) {
            $groups[(int)$member['school_id']][trim((string)$member['group_name'])][(int)$member['student_id']] = true;
        }
        $entrantStudents = [];
        $seenTeams = [];
        foreach ($matches as $match) {
            if ($match['round'] !== 1) {
                continue;
            }
            foreach ($match['sides'] as $entrant) {
                if (!$entrant) {
                    continue;
                }
                if ((int)$match['row']['schedule_category'] === 2) {
                    $students = [(int)$entrant['user_id']];
                } else {
                    $students = array_keys($groups[$entrant['user_id']][$entrant['group_name']] ?? []);
                    sort($students);
                    if (!$students) {
                        throw new DomainException('A scheduled team has no registered members.');
                    }
                    $signature = $entrant['group_name'] . '|' . implode(',', $students);
                    if (isset($seenTeams[$signature])) {
                        throw new DomainException('The same team appears more than once in the draw.');
                    }
                    $seenTeams[$signature] = true;
                }
                $entrantStudents[$entrant['key']] = $students;
            }
        }

        return $entrantStudents;
    }
}
