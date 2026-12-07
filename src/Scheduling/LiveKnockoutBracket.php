<?php
declare(strict_types=1);

namespace App\Scheduling;

use DomainException;

/**
 * Resolves a saved knockout draw without changing the projected schedule rows.
 */
final class LiveKnockoutBracket
{
    /**
     * @param list<array<string,mixed>> $rows Scheduled rows for one event.
     * @param array<int,string> $results Match id => first-round entrant key.
     * @return array<int,array<string,mixed>> Match data keyed by scheduling row id.
     */
    public static function resolve(array $rows, array $results): array
    {
        if (!$rows) {
            if ($results) {
                throw new DomainException('Saved results exist without a draw.');
            }
            return [];
        }
        usort($rows, static fn ($a, $b) => [
            (int)$a['round_number'], (int)$a['match_number'], (int)$a['id'],
        ] <=> [
            (int)$b['round_number'], (int)$b['match_number'], (int)$b['id'],
        ]);
        $maxRound = max(array_map(static fn ($row) => (int)$row['round_number'], $rows));
        $lastRound = array_values(array_filter($rows, static fn ($row) => (int)$row['round_number'] === $maxRound));
        if (count($lastRound) > 2) {
            throw new DomainException('The final round contains too many matches.');
        }

        $thirdId = null;
        if (count($lastRound) === 2) {
            $first = $lastRound[0];
            $second = $lastRound[1];
            if ($maxRound < 2 || (int)$first['match_number'] >= (int)$second['match_number']
                || (int)$first['schtimeautoid1'] <= 0 || (int)$first['schtimeautoid2'] <= 0
                || (int)$first['schtimeautoid1'] !== (int)$second['schtimeautoid1']
                || (int)$first['schtimeautoid2'] !== (int)$second['schtimeautoid2']) {
                throw new DomainException('The final and third-place matches have invalid feeders.');
            }
            $thirdId = (int)$second['id'];
        }

        $matches = [];
        $winnerUses = [];
        $entrants = [];
        $numbers = [];
        $category = (int)($rows[0]['schedule_category'] ?? 0);
        if (!in_array($category, [2, 3], true)) {
            throw new DomainException('The event is not a supported knockout category.');
        }
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            $round = (int)$row['round_number'];
            $number = (int)$row['match_number'];
            $bye = (int)($row['is_bye'] ?? 0) === 1;
            if ($id <= 0 || $round < 1 || $number < 1 || isset($matches[$id])
                || isset($numbers[$round][$number]) || (int)($row['schedule_category'] ?? 0) !== $category) {
                throw new DomainException('The draw contains an invalid match.');
            }
            $numbers[$round][$number] = true;
            $sides = [null, null];
            $feeders = [(int)($row['schtimeautoid1'] ?? 0), (int)($row['schtimeautoid2'] ?? 0)];
            if ($round === 1) {
                if ($feeders !== [0, 0]) {
                    throw new DomainException('A first-round match has unexpected feeders.');
                }
                foreach ([['user_id', 'group_name'], ['user_id_opponent', 'group_name_opponent']] as $side => [$userField, $groupField]) {
                    $userId = (int)($row[$userField] ?? 0);
                    if ($userId > 0) {
                        $group = trim((string)($row[$groupField] ?? ''));
                        if ($category === 3 && $group === '') {
                            throw new DomainException('A team is missing its group name.');
                        }
                        $identity = $category === 3 ? $userId . '|' . $group : (string)$userId;
                        if (isset($entrants[$identity])) {
                            throw new DomainException('The draw contains a duplicate participant or team.');
                        }
                        $entrants[$identity] = true;
                        $sides[$side] = ['key' => $id . ':' . ($side + 1), 'user_id' => $userId, 'group_name' => $group];
                    }
                }
                if (!$sides[0] || ($bye ? $sides[1] !== null : $sides[1] === null)) {
                    throw new DomainException('A first-round match has invalid participants.');
                }
            } else {
                if ($feeders[0] <= 0 || (!$bye && $feeders[1] <= 0) || ($bye && $feeders[1] > 0)
                    || ($feeders[1] > 0 && $feeders[0] === $feeders[1])) {
                    throw new DomainException('A later match has invalid feeders.');
                }
                foreach ($feeders as $side => $feederId) {
                    if ($feederId === 0) {
                        continue;
                    }
                    if (!isset($matches[$feederId]) || $matches[$feederId]['round'] !== $round - 1) {
                        throw new DomainException('A match refers to an invalid earlier round.');
                    }
                    $third = $id === $thirdId;
                    if ($third && $matches[$feederId]['bye']) {
                        throw new DomainException('A third-place match cannot follow a bye.');
                    }
                    $sides[$side] = $matches[$feederId][$third ? 'loser' : 'winner'];
                    if (!$third) {
                        $winnerUses[$feederId] = ($winnerUses[$feederId] ?? 0) + 1;
                    }
                }
            }

            $winner = null;
            $loser = null;
            $recorded = $results[$id] ?? null;
            if ($bye) {
                if ($recorded !== null) {
                    throw new DomainException('A bye cannot have a recorded result.');
                }
                $winner = $sides[0];
            } elseif ($recorded !== null) {
                if (!$sides[0] || !$sides[1]) {
                    throw new DomainException('A result exists before both participants are known.');
                }
                if ($recorded === $sides[0]['key']) {
                    [$winner, $loser] = [$sides[0], $sides[1]];
                } elseif ($recorded === $sides[1]['key']) {
                    [$winner, $loser] = [$sides[1], $sides[0]];
                } else {
                    throw new DomainException('A saved winner is not a participant in the match.');
                }
            }
            $matches[$id] = [
                'row' => $row,
                'round' => $round,
                'feeders' => array_values(array_filter($feeders)),
                'sides' => $sides,
                'winner' => $winner,
                'loser' => $loser,
                'bye' => $bye,
                'third_place' => $id === $thirdId,
            ];
        }
        foreach ($matches as $id => $match) {
            if ($match['round'] < $maxRound && ($winnerUses[$id] ?? 0) !== 1) {
                throw new DomainException('An earlier match is not linked to exactly one later match.');
            }
        }
        foreach ($results as $matchId => $_) {
            if (!isset($matches[$matchId])) {
                throw new DomainException('A saved result refers to a missing match.');
            }
        }

        return $matches;
    }

    /** @return array<int,array{matchId:int,entrant:array}> */
    public static function placements(array $matches): array
    {
        if (!$matches) {
            return [];
        }
        $lastRound = max(array_column($matches, 'round'));
        $finalId = $playoffId = null;
        foreach ($matches as $id => $match) {
            if ($match['round'] === $lastRound) {
                if ($match['third_place']) {
                    $playoffId = $id;
                } else {
                    $finalId = $id;
                }
            }
        }
        $places = [];
        $final = $matches[$finalId];
        if ($final['winner'] && $final['loser']) {
            $places = [
                1 => ['matchId' => $finalId, 'entrant' => $final['winner']],
                2 => ['matchId' => $finalId, 'entrant' => $final['loser']],
            ];
            if ($playoffId === null && count($final['feeders']) === 2) {
                $first = $matches[$final['feeders'][0]];
                $second = $matches[$final['feeders'][1]];
                if ($first['bye'] !== $second['bye']) {
                    $loser = $first['loser'] ?? $second['loser'];
                    if ($loser) {
                        $places[3] = ['matchId' => $finalId, 'entrant' => $loser];
                    }
                }
            }
        }
        if ($playoffId !== null) {
            $playoff = $matches[$playoffId];
            if ($playoff['winner'] && $playoff['loser']) {
                $places[3] = ['matchId' => $playoffId, 'entrant' => $playoff['winner']];
                $places[4] = ['matchId' => $playoffId, 'entrant' => $playoff['loser']];
            }
        }

        return $places;
    }

    /**
     * Prevent changing a result while any dependent match has a result.
     *
     * @param array<int,array<string,mixed>> $matches Resolved draw.
     * @param array<int,string> $results Existing results.
     */
    public static function assertCanChange(int $matchId, array $matches, array $results): void
    {
        $queue = [$matchId];
        $visited = [];
        while ($queue) {
            $current = array_shift($queue);
            foreach ($matches as $id => $match) {
                if (isset($visited[$id]) || !in_array($current, $match['feeders'], true)) {
                    continue;
                }
                if (isset($results[$id])) {
                    throw new DomainException('Clear the affected later match results before changing this winner.');
                }
                $visited[$id] = true;
                $queue[] = $id;
            }
        }

    }

    /**
     * @param array<int,array<string,mixed>> $matches
     * @param array<string,list<int>> $entrantStudents
     * @return list<int>
     */
    public static function confirmedMatchesForStudent(array $matches, array $entrantStudents, int $studentId): array
    {
        $ids = [];
        foreach ($matches as $id => $match) {
            if ($match['bye']) {
                continue;
            }
            foreach ($match['sides'] as $side) {
                if ($side && in_array($studentId, $entrantStudents[$side['key']] ?? [], true)) {
                    $ids[] = (int)$id;
                    break;
                }
            }
        }

        return $ids;
    }
}
