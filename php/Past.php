<?php

declare(strict_types=1);

namespace Insights;

use Carbon\CarbonImmutable;

/** Reads what was, in the finest step that is still there. */
final class Past
{
    /** Seconds the minutes and the quarters are kept. Two weeks and a bit of quarters, so that a week can be compared with the one before. */
    public const int MINUTES = 93_600;

    public const int QUARTERS = 1_382_400;

    /** Points a chart can show side by side. */
    private const int WIDE = 400;

    private const array WIDTHS = [60, 300, 900, 1800, 3600, 7200, 10_800, 21_600, 43_200, 86_400];

    public static function step(int $from, int $to, int $now): int
    {
        return match (true) {
            $to - $from <= 90_000 && $from >= $now - self::MINUTES => Strips::MINUTES,
            $to - $from <= 700_000 && $from >= $now - self::QUARTERS => Strips::QUARTERS,
            default => Strips::HOURS,
        };
    }

    /**
     * The known points by their time. What was not put together yet is taken from the finer values.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function points(int $kind, int $about, int $step, int $from, int $to): array
    {
        $long = Strips::STEP[$step];
        $from = intdiv($from, $long) * $long;
        if ($step === Strips::MINUTES) {
            return Strips::read($kind, $about, $step, $from, $to);
        }
        $ready = State::get($step === Strips::HOURS ? 'hours' : 'quarters') ?? 0;
        $points = $from < $ready ? Strips::read($kind, $about, $step, $from, min($to, $ready)) : [];
        if ($to > $ready) {
            $points += self::wide(self::points($kind, $about, $step - 1, max($from, $ready), $to), $long, 0);
        }

        return $points;
    }

    /** @param array<int, array<string, mixed>> $points @return array<int, array<string, mixed>> */
    public static function wide(array $points, int $long, int $offset): array
    {
        $groups = [];
        foreach ($points as $time => $point) {
            $groups[intdiv($time + $offset, $long) * $long - $offset][] = $point;
        }

        return array_map(Point::merge(...), $groups);
    }

    /** Seconds of one point of the chart. */
    public static function width(int $step, int $from, int $to): int
    {
        foreach (self::WIDTHS as $width) {
            if ($width >= Strips::STEP[$step] && ($to - $from) / $width <= self::WIDE) {
                return $width;
            }
        }

        return 86_400;
    }

    /** So that steps of hours and days begin at the hours and days of the reader. */
    public static function offset(int $time, string $zone, int $width): int
    {
        return $width < 3600 ? 0 : CarbonImmutable::createFromTimestamp($time, $zone)->getOffset() + 86_400;
    }

    /**
     * For the browser: [time, minutes known, minutes on, cpu, cpu_most, memory, memory_most, disk, rx, tx, players, players_most], rx and tx in bytes a second.
     *
     * @param array<int, array<string, mixed>> $points
     * @return list<list<float|int|null>>
     */
    public static function rows(array $points, int $shift = 0): array
    {
        ksort($points);
        $rows = [];
        foreach ($points as $time => $one) {
            $a_second = fn (?float $bytes): ?float => $bytes === null ? null : round($bytes / ($one['n'] * 60));
            $rows[] = [$time + $shift, $one['n'], $one['on'], self::short($one['cpu']), self::short($one['cpu_most']), self::short($one['memory'], 0), self::short($one['memory_most'], 0), self::short($one['disk'], 0), $a_second($one['rx']), $a_second($one['tx']), self::short($one['players']), $one['players_most']];
        }

        return $rows;
    }

    private static function short(?float $value, int $digits = 1): ?float
    {
        return $value === null ? null : round($value, $digits);
    }

    /** What a stretch of time comes to. @param array<int, array<string, mixed>> $points @return array<string, float|int|null>|null */
    public static function whole(array $points): ?array
    {
        ksort($points);

        return Point::merge(array_values($points));
    }
}
