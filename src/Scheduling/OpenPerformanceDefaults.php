<?php
declare(strict_types=1);

namespace App\Scheduling;

final class OpenPerformanceDefaults
{
    public static function forEvent(string $eventNumber, int $seasonYear): ?array
    {
        if ($seasonYear < 2026 || !in_array($eventNumber, ['656', '780', '782', '870', '871'], true)) {
            return null;
        }

        return [
            'pinned_day' => 'Wednesday',
            'pinned_start_time' => '09:00:00',
            'pinned_room_id' => null,
            'available_from_time' => null,
            'available_to_time' => null,
            'concurrent_students_at_once' => null,
        ];
    }

    public static function usesWednesday(string $eventNumber, int $seasonYear, ?string $day): bool
    {
        return self::forEvent($eventNumber, $seasonYear) !== null && $day === 'Wednesday';
    }

    /**
     * Prefer a Wednesday within the convention; otherwise use the Wednesday
     * in its first week as the point from which to look for later dates.
     */
    public static function wednesday(string $startDate, int $numberOfDays): string
    {
        $date = new \DateTimeImmutable($startDate);
        $weekday = (int)$date->format('N');
        $nextWednesday = (3 - $weekday + 7) % 7;
        $offset = $nextWednesday < max(1, $numberOfDays) ? $nextWednesday : 3 - $weekday;

        return $date->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->format('Y-m-d');
    }
}
