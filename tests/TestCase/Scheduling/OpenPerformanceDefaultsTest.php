<?php
declare(strict_types=1);

namespace App\Test\TestCase\Scheduling;

use App\Controller\Admin\SchedulingtimingsController;
use App\Scheduling\OpenPerformanceDefaults;
use App\Scheduling\SlotPlanner;
use App\Scheduling\TimetableLedger;
use PHPUnit\Framework\TestCase;

class OpenPerformanceDefaultsTest extends TestCase
{
    private function bands(string $startDate, int $days, ?string $firstDayEnd = null): array
    {
        $controller = (new \ReflectionClass(SchedulingtimingsController::class))->newInstanceWithoutConstructor();
        $schedule = (object)[
            'start_date' => $startDate,
            'number_of_days' => $days,
            'normal_starting_time' => '08:00:00',
            'normal_finish_time' => '17:00:00',
            'lunch_time_start' => '12:00:00',
            'lunch_time_end' => '13:00:00',
            'starting_different_time_first_day_yes_no' => $firstDayEnd !== null,
            'different_first_day_start_time' => '08:00:00',
            'different_first_day_end_time' => $firstDayEnd,
        ];
        $tweak = (object)OpenPerformanceDefaults::forEvent('871', 2026);

        return (new \ReflectionMethod($controller, 'buildCategory4EventBands'))->invoke($controller, $schedule, $tweak, true);
    }

    public function testDefaultsApplyOnlyToRequestedEventsFrom2026(): void
    {
        foreach (['656', '780', '782', '870', '871'] as $number) {
            $default = OpenPerformanceDefaults::forEvent($number, 2026);
            $this->assertSame('Wednesday', $default['pinned_day']);
            $this->assertSame('09:00:00', $default['pinned_start_time']);
        }
        $this->assertNull(OpenPerformanceDefaults::forEvent('871', 2025));
        $this->assertNull(OpenPerformanceDefaults::forEvent('872', 2026));
        $this->assertFalse(OpenPerformanceDefaults::usesWednesday('871', 2026, 'Friday'));
    }

    public function testStartsWednesdayAfterNineAndAllowsLaterDays(): void
    {
        $bands = $this->bands('2026-10-27', 3);
        $this->assertSame('2026-10-28', $bands[0]['date']);
        $this->assertSame('09:00:00', $bands[0]['start']);
        $this->assertSame('2026-10-29', $bands[2]['date']);
        $this->assertSame('08:00:00', $bands[2]['start']);
    }

    public function testMissingWednesdayUsesNextAvailableDayButNeverAnEarlierDay(): void
    {
        $bands = $this->bands('2026-10-29', 2);
        $this->assertSame('2026-10-29', $bands[0]['date']);
        $this->assertSame('09:00:00', $bands[0]['start']);
        $this->assertSame([], $this->bands('2026-10-26', 2));
    }

    public function testLongConventionUsesWednesdayWithinItsDates(): void
    {
        $bands = $this->bands('2026-10-29', 7);
        $this->assertSame('2026-11-04', $bands[0]['date']);
        $this->assertSame('09:00:00', $bands[0]['start']);
    }

    public function testFallsForwardWhenWednesdayEndsBeforeNine(): void
    {
        $bands = $this->bands('2026-10-28', 2, '08:30:00');
        $this->assertSame('2026-10-29', $bands[0]['date']);
        $this->assertSame('09:00:00', $bands[0]['start']);
    }

    public function testFiveEventsCanShareOneRoomWithoutOverlapping(): void
    {
        $ledger = new TimetableLedger();
        $bands = $this->bands('2026-10-27', 3);
        $planner = new SlotPlanner($ledger, static fn ($band, $room, $start, $finish) => [
            'start' => $start,
            'finish' => $finish,
        ], [], [], 5);
        $startTimes = [];
        foreach ([656, 780, 782, 870, 871] as $eventId) {
            $result = $planner->place([['id' => (string)$eventId, 'students' => []]], $bands, [1 => 1], 20, $eventId);
            $this->assertSame([], $result['unscheduled']);
            $this->assertSame('2026-10-28', $result['placed'][(string)$eventId]['date']);
            $startTimes[] = $result['placed'][(string)$eventId]['start'];
        }
        $this->assertSame(['09:00:00', '09:20:00', '09:40:00', '10:00:00', '10:20:00'], $startTimes);
    }

    public function testFullWednesdayOverflowsToThursday(): void
    {
        $ledger = new TimetableLedger();
        $ledger->book(1, '2026-10-28', '09:00:00', '17:00:00', 999, []);
        $planner = new SlotPlanner($ledger, static fn ($band, $room, $start, $finish) => [
            'start' => $start,
            'finish' => $finish,
        ], [], [], 5);
        $result = $planner->place([['id' => 'choir', 'students' => []]], $this->bands('2026-10-27', 3), [1 => 1], 20, 871);

        $this->assertSame([], $result['unscheduled']);
        $this->assertSame('2026-10-29', $result['placed']['choir']['date']);
    }
}
