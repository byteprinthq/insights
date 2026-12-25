<?php

declare(strict_types=1);

namespace Insights;

/**
 * When something is full if it goes on like this. The middle of all slopes between two days (Theil and Sen), so one server that comes or goes does not turn
 * it around, with the slowest and the fastest slope that still fit (90 percent, widened, because one day is much like the day before).
 */
final class Forecast
{
    /** Days that have to be known at least, days that are looked at, and days further than which nothing is said. */
    public const int LEAST = 7;

    public const int DAYS = 60;

    private const int FAR = 730;

    /**
     * @param array<int, float> $values the highest of each day, by number of the day
     * @param float|null $now what is used at this moment: a day that touched the top once is not full any more after a clean-up
     * @return array{state: 'unknown'|'full'|'steady'|'far'|'soon', days?: int, early?: int, late?: int|null, sure?: 'good'|'fair'|'poor', known: int}
     */
    public static function of(array $values, float $size, ?float $now = null): array
    {
        ksort($values);
        $count = count($values);
        $known = ['known' => $count];
        if ($size <= 0 || $count === 0) {
            return ['state' => 'unknown'] + $known;
        }
        $last = (float) end($values);
        if ($last >= $size && $now !== null) {
            $last = $now;
        }
        if ($last >= $size) {
            return ['state' => 'full'] + $known;
        }
        if ($count < self::LEAST) {
            return ['state' => 'unknown'] + $known;
        }
        $slopes = [];
        $days = array_keys($values);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $slopes[] = ($values[$days[$j]] - $values[$days[$i]]) / ($days[$j] - $days[$i]);
            }
        }
        sort($slopes);
        $many = count($slopes);
        $slope = ($slopes[intdiv($many - 1, 2)] + $slopes[intdiv($many, 2)]) / 2;
        $spread = 1.645 * 2 * sqrt($count * ($count - 1) * (2 * $count + 5) / 18);
        $slow = $slopes[max(0, (int) floor(($many - $spread) / 2))];
        $fast = $slopes[min($many - 1, (int) ceil(($many + $spread) / 2))];
        // Less than a thousandth of the size in a month is standing still.
        if ($slope <= $size / 30_000) {
            return ['state' => 'steady'] + $known;
        }
        $left = $size - $last;
        $when = (int) ceil($left / $slope);
        if ($when > self::FAR) {
            return ['state' => 'far'] + $known;
        }
        $early = max(1, (int) floor($left / $fast));
        $late = $slow > 0 && $left / $slow <= self::FAR ? (int) ceil($left / $slow) : null;

        return [
            'state' => 'soon', 'days' => max(1, $when), 'early' => $early, 'late' => $late,
            'sure' => match (true) {
                $late !== null && $count >= 21 && $late <= 1.5 * $early + 2 => 'good',
                $late !== null && $count >= 14 && $late <= 3 * $early + 2 => 'fair',
                default => 'poor',
            },
        ] + $known;
    }

    /** The disk or the memory of a node or server, one value for each day. @return array<int, float> */
    public static function days(int $kind, int $about, int $now, string $name): array
    {
        $values = [];
        foreach (Past::points($kind, $about, Strips::HOURS, $now - self::DAYS * 86_400, $now) as $time => $point) {
            if ($point[$name] !== null) {
                $day = intdiv($now - 1 - $time, 86_400);
                // The highest of a day: what is deleted in the night comes back in the morning.
                $values[self::DAYS - $day] = max($values[self::DAYS - $day] ?? 0.0, (float) $point[$name]);
            }
        }

        return $values;
    }
}
