<?php
declare(strict_types=1);

namespace App\Scheduling;

use App\Service\CombinedTeams;
use App\Service\GuidelineBreachPolicy;
use Cake\ORM\Table;
use DomainException;

final class KnockoutPlacementEvaluations
{
    private const POINTS = [1 => 12, 2 => 10, 3 => 8, 4 => 6];

    public function __construct(private Table $submissions, private Table $evaluations)
    {
    }

    public function record(int $seasonId, int $eventId, int $judgeId, int $matchId, array $before, array $after): void
    {
        foreach (self::POINTS as $place => $points) {
            if (($before[$place]['matchId'] ?? null) !== $matchId && ($after[$place]['matchId'] ?? null) !== $matchId) {
                continue;
            }
            $slug = "knockout-placement-$seasonId-$eventId-$place";
            $evaluation = $this->evaluations->find()->where(['slug' => $slug])->first();
            if (!isset($after[$place])) {
                if ($evaluation) {
                    $this->evaluations->getAssociation('Judgeevaluationmarks')->getTarget()
                        ->deleteAll(['judgeevaluation_id' => $evaluation->id]);
                    $this->evaluations->deleteOrFail($evaluation);
                }
                continue;
            }

            $submission = $this->submission($seasonId, $eventId, $after[$place]['entrant']);
            $manual = $this->evaluations->find()->where([
                'eventsubmission_id' => $submission->id,
                'uploaded_by_user_id' => $judgeId,
                'place' => $place,
                'total_marks_obtained' => $points,
                'total_marks_possible' => 12,
                'slug !=' => $slug,
            ])->first();
            if ($manual && !$evaluation) {
                // An equivalent placement already submitted by this judge is visible in the list.
                continue;
            }
            if (!$evaluation) {
                $evaluation = $this->evaluations->newEmptyEntity();
                $evaluation->slug = $slug;
            }
            foreach ([
                'conventionregistration_id', 'conventionseason_id', 'convention_id', 'season_id', 'season_year',
                'event_id', 'event_id_number', 'user_id', 'student_id', 'group_name',
            ] as $field) {
                $evaluation->set($field, $submission->get($field));
            }
            $evaluation->eventsubmission_id = $submission->id;
            $evaluation->uploaded_by_user_id = $judgeId;
            $evaluation->place = $place;
            $evaluation->total_marks_possible = 12;
            $evaluation->total_marks_obtained = $points;
            $evaluation->did_not_attend = 0;
            $evaluation->withdraw_yes_no = 0;
            $evaluation->created = $evaluation->modified = date('Y-m-d H:i:s');
            $this->evaluations->saveOrFail($evaluation);
        }
    }

    private function submission(int $seasonId, int $eventId, array $entrant): object
    {
        $group = $entrant['group_name'];
        $query = $this->submissions->find()->where([
            'conventionseason_id' => $seasonId,
            'event_id' => $eventId,
            'OR' => [
                'guideline_breach !=' => GuidelineBreachPolicy::STATUS_ACCEPTED,
                'guideline_breach IS' => null,
            ],
        ]);
        if ($group === '') {
            $query->where(['student_id' => $entrant['user_id']]);
        } else {
            $query->where([
                'group_name' => $group,
                'user_id' => $entrant['user_id'],
                'OR' => ['student_id' => 0, 'student_id IS' => null],
            ]);
        }
        $matches = $query->limit(2)->all()->toList();
        if (!$matches && $group !== '') {
            $db = $this->submissions->getConnection();
            if ((new CombinedTeams($db))->available()) {
                $matches = $this->submissions->find()
                    ->innerJoin(['Team' => 'combined_teams'], ['Team.id = Eventsubmissions.combined_team_id'])
                    ->where([
                        'Team.conventionseason_id' => $seasonId,
                        'Team.event_id' => $eventId,
                        'Team.group_name' => $group,
                        'Team.status' => 1,
                        'AND' => [
                            ['OR' => ['Team.school_low_id' => $entrant['user_id'], 'Team.school_high_id' => $entrant['user_id']]],
                            ['OR' => [
                                'Eventsubmissions.guideline_breach !=' => GuidelineBreachPolicy::STATUS_ACCEPTED,
                                'Eventsubmissions.guideline_breach IS' => null,
                            ]],
                        ],
                    ])->limit(2)->all()->toList();
            }
        }
        if (count($matches) !== 1) {
            throw new DomainException('A placing could not be linked to one eligible event entry. Check the event submissions before saving.');
        }

        return $matches[0];
    }
}
