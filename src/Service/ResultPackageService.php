<?php
declare(strict_types=1);

namespace App\Service;

use App\Service\GuidelineBreachPolicy;
use Cake\ORM\Locator\LocatorInterface;
use RuntimeException;

final class ResultPackageService
{
    public function __construct(private LocatorInterface $tables)
    {
    }

    public function events(array $eventIds, int $schoolId, int $seasonId, int $registrationId): array
    {
        $eventIds = array_values(array_unique(array_map('intval', $eventIds)));
        if (!$eventIds) {
            return [];
        }

        $positionsByEvent = [];
        $studentIds = [];
        $groupPositionIds = [];
        $positions = $this->tables->get('Resultpositions')->find()
            ->where([
                'Resultpositions.user_id' => $schoolId,
                'Resultpositions.conventionseason_id' => $seasonId,
                'Resultpositions.event_id IN' => $eventIds,
                'Resultpositions.position >' => 0,
                'Resultpositions.position <=' => 6,
            ])
            ->orderBy(['Resultpositions.position' => 'ASC', 'Resultpositions.id' => 'ASC'])
            ->enableHydration(false)->all()->toList();
        $submissionIds = array_values(array_unique(array_filter(array_map(
            static fn(array $position): int => (int)($position['eventsubmission_id'] ?? 0),
            $positions
        ))));
        $acceptedSubmissionIds = [];
        if ($submissionIds) {
            $acceptedSubmissions = $this->tables->get('Eventsubmissions')->find()
                ->select(['id'])
                ->where([
                    'Eventsubmissions.id IN' => $submissionIds,
                    'Eventsubmissions.guideline_breach' => GuidelineBreachPolicy::STATUS_ACCEPTED,
                ])
                ->all();
            foreach ($acceptedSubmissions as $submission) {
                $acceptedSubmissionIds[(int)$submission->id] = true;
            }
        }

        foreach ($positions as $position) {
            if (isset($acceptedSubmissionIds[(int)($position['eventsubmission_id'] ?? 0)])) {
                continue;
            }
            $positionsByEvent[(int)$position['event_id']][] = $position;
            if ((int)$position['student_id'] > 0) {
                $studentIds[] = (int)$position['student_id'];
            } elseif (!empty($position['group_name'])) {
                $groupPositionIds[] = (int)$position['id'];
            }
        }

        $groupMembers = [];
        if ($groupPositionIds) {
            // Let the database compare legacy group names using its existing collation.
            $members = $this->tables->get('Crstudentevents')->find()
                ->select([
                    'position_id' => 'PackagePositions.id',
                    'student_id' => 'Crstudentevents.student_id',
                ])
                ->innerJoin(['PackagePositions' => 'resultpositions'], [
                    'PackagePositions.event_id = Crstudentevents.event_id',
                    'PackagePositions.group_name = Crstudentevents.group_name',
                    'PackagePositions.conventionseason_id = Crstudentevents.conventionseason_id',
                    'PackagePositions.user_id = Crstudentevents.user_id',
                ])
                ->where([
                    'PackagePositions.id IN' => $groupPositionIds,
                    'Crstudentevents.user_id' => $schoolId,
                    'Crstudentevents.conventionseason_id' => $seasonId,
                ])
                ->orderBy(['Crstudentevents.id' => 'ASC'])
                ->enableHydration(false)->all();
            foreach ($members as $member) {
                $groupMembers[(int)$member['position_id']][] = (int)$member['student_id'];
                $studentIds[] = (int)$member['student_id'];
            }
        }

        $students = [];
        if ($studentIds) {
            $rows = $this->tables->get('Users')->find()
                ->select(['Users.id', 'Users.first_name', 'Users.middle_name', 'Users.last_name', 'Users.school_id'])
                ->contain(['Schools' => ['fields' => ['Schools.id', 'Schools.first_name']]])
                ->where(['Users.id IN' => array_values(array_unique($studentIds))])
                ->enableHydration(false)->all();
            foreach ($rows as $student) {
                $students[(int)$student['id']] = $student;
            }
        }

        $nomineeScope = [
            ['Eventsubmissions.user_id' => $schoolId],
            ['Eventsubmissions.conventionregistration_id' => $registrationId],
        ];
        if ($studentIds) {
            $nomineeScope[] = ['Eventsubmissions.student_id IN' => array_values(array_unique($studentIds))];
        }
        $submissionScope = [[
            'Eventsubmissions.conventionseason_id' => $seasonId,
            'Eventsubmissions.event_id IN' => $eventIds,
            'OR' => $nomineeScope,
        ]];
        if ($submissionIds) {
            $submissionScope[] = ['Eventsubmissions.id IN' => array_values(array_unique($submissionIds))];
        }
        $submissions = $this->tables->get('Eventsubmissions')->find()
            ->select([
                'id', 'event_id', 'student_id', 'user_id', 'conventionseason_id',
                'conventionregistration_id', 'guideline_breach',
            ])
            ->where([
                'Eventsubmissions.command_performance' => 1,
                'AND' => [
                    ['OR' => $submissionScope],
                    ['OR' => [
                        ['Eventsubmissions.guideline_breach !=' => GuidelineBreachPolicy::STATUS_ACCEPTED],
                        ['Eventsubmissions.guideline_breach_level' => GuidelineBreachPolicy::LEVEL_MINOR],
                        ['Eventsubmissions.guideline_breach IS' => null],
                    ]],
                ],
            ])
            ->enableHydration(false)->all();
        $submissionCp = $eventCp = $schoolCp = $registrationCp = $studentCp = [];
        foreach ($submissions as $submission) {
            $submissionCp[(int)$submission['id']] = true;
            if ((int)$submission['conventionseason_id'] !== $seasonId) {
                continue;
            }
            $eventId = (int)$submission['event_id'];
            $sameSchool = (int)$submission['user_id'] === $schoolId;
            $sameRegistration = (int)$submission['conventionregistration_id'] === $registrationId;
            if ($sameSchool) {
                $schoolCp[$eventId] = true;
            }
            if ($sameRegistration) {
                $registrationCp[$eventId] = true;
            }
            if ($sameSchool && $sameRegistration) {
                $eventCp[$eventId] = true;
            }
            $studentCp[$eventId][(int)$submission['student_id']] = true;
        }

        $result = [];
        $events = $this->tables->get('Events')->find()
            ->select(['id', 'event_name', 'event_id_number'])
            ->where(['Events.id IN' => $eventIds])
            ->orderBy(['Events.event_id_number' => 'ASC'])
            ->enableHydration(false)->all();
        foreach ($events as $event) {
            $eventId = (int)$event['id'];
            $eventPositions = $positionsByEvent[$eventId] ?? [];
            if (!$eventPositions && !isset($eventCp[$eventId])) {
                continue;
            }
            foreach ($eventPositions as &$position) {
                $position['showName'] = '';
                $position['showSchoolName'] = '';
                $position['commandPerformance'] = isset($eventCp[$eventId]);
                $ids = (int)$position['student_id'] > 0
                    ? [(int)$position['student_id']]
                    : ($groupMembers[(int)$position['id']] ?? []);
                $names = [];
                foreach ($ids as $id) {
                    if (!isset($students[$id])) {
                        throw new RuntimeException('Result package references a missing student: ' . $id);
                    }
                    $student = $students[$id];
                    if (!isset($student['Schools']['first_name'])) {
                        throw new RuntimeException('Result package student references a missing school: ' . $id);
                    }
                    $names[] = $student['first_name'] . ' ' . $student['middle_name'] . ' ' . $student['last_name'];
                    $position['showSchoolName'] = $student['Schools']['first_name'];
                }
                $position['showName'] = implode(', ', $names);
                if ((int)$position['student_id'] > 0) {
                    $position['commandPerformance'] = isset($submissionCp[(int)$position['eventsubmission_id']])
                        || isset($studentCp[$eventId][(int)$position['student_id']])
                        || isset($schoolCp[$eventId])
                        || isset($registrationCp[$eventId]);
                }
            }
            unset($position);
            $event['positions'] = $eventPositions;
            $result[] = $event;
        }

        return $result;
    }

    public function individuals(int $schoolId, int $seasonId, int $registrationId): array
    {
        $positions = $this->tables->get('Resultpositions')->find()
            ->where([
                'Resultpositions.user_id' => $schoolId,
                'Resultpositions.conventionseason_id' => $seasonId,
                'Resultpositions.position >' => 0,
                'Resultpositions.position <=' => 6,
            ])
            ->notMatching('Eventsubmissions', static function ($query) {
                return $query->where(['Eventsubmissions.guideline_breach' => GuidelineBreachPolicy::STATUS_ACCEPTED]);
            })
            ->contain(['Events' => ['fields' => ['Events.id', 'Events.event_name', 'Events.event_id_number']]])
            ->orderBy(['Resultpositions.position' => 'ASC', 'Resultpositions.id' => 'ASC'])
            ->enableHydration(false)->all()->toList();

        $direct = [];
        foreach ($positions as $position) {
            if ((int)$position['student_id'] > 0) {
                $direct[(int)$position['student_id']][] = $position;
            }
        }
        if (!$direct) {
            return [];
        }
        $studentIds = array_keys($direct);
        $positionsById = array_column($positions, null, 'id');
        $memberships = $this->tables->get('Crstudentevents')->find();
        $memberships->select([
            'id' => 'Crstudentevents.id',
            'student_id' => 'Crstudentevents.student_id',
            'event_id' => 'Crstudentevents.event_id',
            'group_name' => 'Crstudentevents.group_name',
            'position_id' => $memberships->func()->min('PackagePositions.id'),
        ])
            // Compare legacy group names using the database collation.
            ->leftJoin(['PackagePositions' => 'resultpositions'], [
                'PackagePositions.event_id = Crstudentevents.event_id',
                'PackagePositions.id IN' => array_keys($positionsById),
                'OR' => [
                    'PackagePositions.group_name = Crstudentevents.group_name',
                    'Crstudentevents.group_name IS' => null,
                    'Crstudentevents.group_name IN' => ['', '0'],
                ],
            ], ['PackagePositions.id' => 'integer'])
            ->where([
                'Crstudentevents.user_id' => $schoolId,
                'Crstudentevents.conventionseason_id' => $seasonId,
                'Crstudentevents.student_id IN' => $studentIds,
                'Crstudentevents.event_id >' => 0,
            ])
            ->groupBy(['Crstudentevents.id', 'Crstudentevents.student_id', 'Crstudentevents.event_id', 'Crstudentevents.group_name'])
            ->orderBy(['Crstudentevents.id' => 'ASC'])
            ->enableHydration(false);
        $groups = [];
        foreach ($memberships->all() as $membership) {
            $groups[(int)$membership['student_id']][] = $membership;
        }

        $submissionScope = [[
            'conventionseason_id' => $seasonId,
            'event_id IN' => array_values(array_unique(array_column($positions, 'event_id'))),
            'OR' => [
                'student_id IN' => $studentIds,
                'user_id IN' => $studentIds,
                'conventionregistration_id' => $registrationId,
            ],
        ]];
        $submissionIds = array_values(array_unique(array_filter(array_column($positions, 'eventsubmission_id'))));
        if ($submissionIds) {
            $submissionScope[] = ['id IN' => $submissionIds];
        }
        $submissions = $this->tables->get('Eventsubmissions')->find()
            ->select(['id', 'event_id', 'student_id', 'user_id', 'conventionseason_id', 'conventionregistration_id'])
            ->where(['command_performance' => 1, 'OR' => $submissionScope])
            ->enableHydration(false)->all();
        $submissionCp = $studentCp = $userCp = $registrationCp = [];
        foreach ($submissions as $submission) {
            $submissionCp[(int)$submission['id']] = true;
            if ((int)$submission['conventionseason_id'] === $seasonId) {
                $eventId = (int)$submission['event_id'];
                $studentCp[$eventId][(int)$submission['student_id']] = true;
                $userCp[$eventId][(int)$submission['user_id']] = true;
                if ((int)$submission['conventionregistration_id'] === $registrationId) {
                    $registrationCp[$eventId] = true;
                }
            }
        }

        $students = $this->tables->get('Users')->find()
            ->select(['id', 'first_name', 'middle_name', 'last_name', 'birth_year', 'gender'])
            ->where(['id IN' => $studentIds])
            ->orderBy(['first_name' => 'ASC'])
            ->all();
        $reports = [];
        foreach ($students as $student) {
            $studentId = (int)$student->id;
            $seenEvents = $placements = [];
            foreach ($direct[$studentId] as $position) {
                $eventId = (int)$position['event_id'];
                if ($eventId && !isset($seenEvents[$eventId])) {
                    $seenEvents[$eventId] = true;
                    $placements[] = [$position, null];
                }
            }
            foreach ($groups[$studentId] ?? [] as $membership) {
                $eventId = (int)$membership['event_id'];
                if (isset($seenEvents[$eventId])) {
                    continue;
                }
                $seenEvents[$eventId] = true;
                if ($membership['position_id'] !== null) {
                    $placements[] = [$positionsById[$membership['position_id']], $membership];
                }
            }

            $rows = [];
            foreach ($placements as [$position, $membership]) {
                $eventId = (int)$position['event_id'];
                $rows[] = [
                    'place' => $membership === null
                        ? $position['position']
                        : 'Group:' . $membership['group_name'] . ' Place:' . $position['position'],
                    'points' => $position['points_obtained'],
                    'event_name' => $position['Events']['event_name'] ?? '',
                    'event_id_number' => $position['Events']['event_id_number'] ?? '',
                    'commandPerformance' => isset($submissionCp[(int)$position['eventsubmission_id']])
                        || isset($studentCp[$eventId][$studentId])
                        || isset($userCp[$eventId][$studentId])
                        || isset($registrationCp[$eventId]),
                    'slug' => $membership === null ? $position['slug'] : null,
                ];
            }
            $reports[] = ['student' => $student, 'rows' => $rows];
        }

        return $reports;
    }
}
