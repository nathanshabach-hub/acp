<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Connection;
use DomainException;

final class ConventionStatistics
{
    public function __construct(private Connection $db)
    {
    }

    public function answer(int $seasonId, string|array $request): array
    {
        $plan = DashboardAssistant::validatePlan(is_string($request)
            ? ['topic' => $request, 'groupBy' => 'none', 'place' => 0, 'status' => 'all'] : $request);
        $topic = $plan['topic'];
        $season = $this->db->execute(
            'SELECT cs.id, cs.convention_id, cs.season_id, cs.season_year, c.name
             FROM conventionseasons cs JOIN conventions c ON c.id = cs.convention_id WHERE cs.id = ?',
            [$seasonId],
        )->fetch('assoc');
        if (!$season) {
            throw new DomainException('Please select a valid convention season.');
        }
        $topics = $topic === 'overview' ? ['students', 'schools', 'judges', 'registrations', 'payments', 'schedules', 'evaluations'] : [$topic];
        $metrics = [];
        $notes = [];
        $report = null;
        if ($topic === 'results' || $plan['groupBy'] !== 'none' || $plan['status'] !== 'all') {
            [$metrics, $notes, $report] = $this->report($season, $plan);
            $topics = [];
        }
        foreach ($topics as $selected) {
            switch ($selected) {
                case 'students':
                    $count = $this->db->execute(
                        'SELECT COUNT(DISTINCT student_id) FROM conventionregistrationstudents
                         WHERE convention_id = ? AND season_id = ? AND season_year = ? AND student_id > 0',
                        [$season['convention_id'], $season['season_id'], $season['season_year']],
                    )->fetchColumn(0);
                    $metrics[] = ['label' => 'Registered students (unique)', 'value' => (int)$count];
                    break;
                case 'schools':
                case 'judges':
                    $condition = $selected === 'schools' ? "u.user_type = 'School'"
                        : "u.user_type IN ('Judge', 'Teacher_Parent') AND u.is_judge = 1";
                    $count = $this->db->execute(
                        'SELECT COUNT(*) FROM conventionregistrations cr JOIN users u ON u.id = cr.user_id
                         WHERE cr.conventionseason_id = ? AND ' . $condition,
                        [$seasonId],
                    )->fetchColumn(0);
                    $metrics[] = ['label' => $selected === 'schools' ? 'School registrations' : 'Judge registrations', 'value' => (int)$count];
                    break;
                case 'registrations':
                    $count = $this->db->execute(
                        'SELECT COUNT(*) FROM conventionregistrations WHERE conventionseason_id = ?', [$seasonId],
                    )->fetchColumn(0);
                    $metrics[] = ['label' => 'Convention registrations (all statuses)', 'value' => (int)$count];
                    break;
                case 'payments':
                    $rows = $this->db->execute(
                        'SELECT status, COUNT(*) AS total FROM transactions WHERE conventionseason_id = ? GROUP BY status',
                        [$seasonId],
                    )->fetchAll('assoc');
                    $counts = [0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0];
                    foreach ($rows as $row) {
                        $counts[(int)$row['status']] = (int)$row['total'];
                    }
                    $metrics[] = ['label' => 'Transactions (all statuses)', 'value' => array_sum($counts)];
                    $labels = [0 => 'Failed', 1 => 'Confirmed / paid', 2 => 'Pending', 3 => 'Invoiced', 4 => 'Cancelled'];
                    foreach ($counts as $status => $count) {
                        $metrics[] = ['label' => ($labels[$status] ?? ('Unknown status ' . $status)) . ' transactions', 'value' => $count];
                    }
                    $notes[] = 'Payment figures count transactions, not outstanding school balances.';
                    break;
                case 'schedules':
                    $row = $this->db->execute(
                        "SELECT COUNT(*) AS total,
                         COALESCE(SUM(CASE WHEN room_id > 0 AND sch_date_time IS NOT NULL
                           AND COALESCE(start_time, '') <> '' AND COALESCE(finish_time, '') <> ''
                           THEN 1 ELSE 0 END), 0) AS placed
                         FROM schedulingtimings WHERE conventionseasons_id = ?", [$seasonId],
                    )->fetch('assoc');
                    $metrics[] = ['label' => 'Schedule rows', 'value' => (int)$row['total']];
                    $metrics[] = ['label' => 'Placed schedule rows', 'value' => (int)$row['placed']];
                    $metrics[] = ['label' => 'Unplaced schedule rows', 'value' => (int)$row['total'] - (int)$row['placed']];
                    $notes[] = 'Schedule counts describe saved rows only, not missing entries or actual running delays.';
                    break;
                case 'evaluations':
                    $row = $this->db->execute(
                        'SELECT COUNT(*) AS total,
                         COALESCE(SUM(CASE WHEN EXISTS (SELECT 1 FROM judgeevaluations je
                           WHERE je.eventsubmission_id = es.id AND je.conventionseason_id = es.conventionseason_id)
                           THEN 1 ELSE 0 END), 0) AS evaluated
                         FROM eventsubmissions es WHERE es.conventionseason_id = ?', [$seasonId],
                    )->fetch('assoc');
                    $count = $this->db->execute(
                        'SELECT COUNT(*) FROM judgeevaluations WHERE conventionseason_id = ?', [$seasonId],
                    )->fetchColumn(0);
                    $metrics[] = ['label' => 'Submitted evaluations', 'value' => (int)$count];
                    $metrics[] = ['label' => 'Event submissions', 'value' => (int)$row['total']];
                    $metrics[] = ['label' => 'Submissions with at least one evaluation', 'value' => (int)$row['evaluated']];
                    $metrics[] = ['label' => 'Submissions with no evaluation', 'value' => (int)$row['total'] - (int)$row['evaluated']];
                    $notes[] = 'One evaluation does not mean all assigned judges have finished.';
                    break;
            }
        }

        return [
            'topic' => $topic,
            'seasonId' => $seasonId,
            'season' => $season['name'] . ' (' . $season['season_year'] . ')',
            'metrics' => $metrics,
            'notes' => $notes,
            'report' => $report,
            'generatedAt' => date(DATE_ATOM),
        ];
    }

    private function report(array $season, array $plan): array
    {
        $params = [(int)$season['id']];
        $aggregate = 'COUNT(*)';
        $eventId = null;
        $schoolId = null;
        $notes = [];
        switch ($plan['topic']) {
            case 'results':
                $from = 'resultpositions r';
                $where = 'r.conventionseason_id = ? AND r.convention_id = ? AND r.season_id = ? AND r.season_year = ?
                    AND r.position BETWEEN 1 AND 6
                    AND NOT EXISTS (SELECT 1 FROM eventsubmissions es WHERE es.id = r.eventsubmission_id
                        AND es.conventionseason_id = r.conventionseason_id AND es.guideline_breach = ?)';
                array_push($params, $season['convention_id'], $season['season_id'], $season['season_year'], GuidelineBreachPolicy::STATUS_ACCEPTED);
                $ordinals = [1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th', 5 => '5th', 6 => '6th'];
                $label = $plan['place'] ? $ordinals[$plan['place']] . '-place entries' : 'Placed entries (1st-6th)';
                if ($plan['place']) {
                    $where .= ' AND r.position = ?';
                    $params[] = $plan['place'];
                }
                $eventId = 'r.event_id';
                $schoolId = 'r.user_id';
                $notes[] = 'Counts saved result-position entries, not individual award recipients. Team entries count once; ties count separately. Accepted guideline breaches are excluded.';
                break;
            case 'students':
                $from = 'conventionregistrationstudents s
                    JOIN conventionregistrations cr ON cr.id = s.conventionregistration_id';
                $where = 'cr.conventionseason_id = ? AND s.convention_id = ? AND s.season_id = ? AND s.season_year = ? AND s.student_id > 0';
                array_push($params, $season['convention_id'], $season['season_id'], $season['season_year']);
                $aggregate = 'COUNT(DISTINCT s.student_id)';
                $schoolId = 'cr.user_id';
                $label = 'Registered students (unique)';
                break;
            case 'payments':
                $from = 'transactions t';
                $where = 't.conventionseason_id = ?';
                $schoolId = 't.user_id';
                $statuses = ['failed' => 0, 'paid' => 1, 'pending' => 2, 'invoiced' => 3, 'cancelled' => 4];
                $label = 'Transactions';
                if ($plan['status'] !== 'all') {
                    $where .= ' AND t.status = ?';
                    $params[] = $statuses[$plan['status']];
                    $label = ucfirst($plan['status']) . ' transactions';
                }
                $notes[] = 'Counts transactions, not outstanding balances. A school breakdown includes school accounts only.';
                break;
            case 'evaluations':
                $from = 'eventsubmissions es';
                $where = 'es.conventionseason_id = ?';
                $schoolId = 'es.user_id';
                $eventId = 'es.event_id';
                $label = 'Event submissions';
                if ($plan['status'] !== 'all') {
                    $where .= ($plan['status'] === 'unevaluated' ? ' AND NOT EXISTS' : ' AND EXISTS')
                        . ' (SELECT 1 FROM judgeevaluations je WHERE je.eventsubmission_id = es.id
                            AND je.conventionseason_id = es.conventionseason_id)';
                    $label = $plan['status'] === 'unevaluated' ? 'Submissions with no evaluation' : 'Submissions with at least one evaluation';
                }
                $notes[] = 'This report counts event submissions, not individual judge assignments. At least one evaluation does not mean all judges have finished.';
                break;
            case 'schedules':
                $from = 'schedulingtimings st';
                $where = 'st.conventionseasons_id = ?';
                $eventId = 'st.event_id';
                $label = 'Schedule rows';
                if ($plan['status'] !== 'all') {
                    $placed = "st.room_id > 0 AND st.sch_date_time IS NOT NULL
                        AND COALESCE(st.start_time, '') <> '' AND COALESCE(st.finish_time, '') <> ''";
                    $where .= $plan['status'] === 'placed' ? " AND ($placed)" : " AND NOT (COALESCE(($placed), 0))";
                    $label = ucfirst($plan['status']) . ' schedule rows';
                }
                $notes[] = 'Counts saved schedule rows, not missing entries or actual running delays.';
                break;
            default:
                throw new DomainException('This report combination is not available.');
        }
        $dimension = null;
        $groupId = null;
        if ($plan['groupBy'] === 'school' && $schoolId !== null) {
            $from .= " LEFT JOIN users school ON school.id = $schoolId";
            $where .= " AND school.user_type = 'School'";
            $dimension = "COALESCE(NULLIF(school.first_name, ''), 'Unnamed school')";
            $groupId = 'school.id';
        } elseif ($plan['groupBy'] === 'event' && $eventId !== null) {
            $from .= " LEFT JOIN events event ON event.id = $eventId";
            $dimension = "COALESCE(NULLIF(event.event_name, ''), 'Unknown event')";
            $groupId = $eventId;
        }
        $total = (int)$this->db->execute("SELECT $aggregate FROM $from WHERE $where", $params)->fetchColumn(0);
        $table = null;
        if ($dimension !== null) {
            $rows = $this->db->execute(
                "SELECT $dimension AS label, $aggregate AS total FROM $from WHERE $where
                 GROUP BY $groupId, $dimension ORDER BY total DESC, label ASC, $groupId ASC LIMIT 501",
                $params,
            )->fetchAll('assoc');
            if (count($rows) > 500) {
                $notes[] = 'Showing the first 500 groups; the total includes all matching entries.';
                $rows = array_slice($rows, 0, 500);
            }
            $table = [
                'columns' => [ucfirst($plan['groupBy']), $label],
                'rows' => array_map(static fn(array $row): array => [(string)$row['label'], (int)$row['total']], $rows),
            ];
        }

        return [[['label' => $label, 'value' => $total]], $notes, $table];
    }
}
