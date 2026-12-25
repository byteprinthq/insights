<?php

declare(strict_types=1);

namespace Insights;

use Carbon\CarbonImmutable;

/** What stands out in a stretch of time, the most important first. The page makes a plain sentence of each. */
final class Unusual
{
    /** Minutes in a row something has to be full before it is worth a word. */
    private const int LONG = 15;

    private const int MOST = 3;

    /** By how much more or less than the time before is worth a word. */
    private const float MORE = 1.5;

    /**
     * @param array<int, array<string, mixed>> $points by time, not coarser than hours
     * @param array{cpu: float, memory: float, disk: float} $limits 0 means none
     * @param list<array{at: int, kind: string, text: string|null}> $marks
     * @param array<string, mixed>|null $was the whole of the time before
     * @return list<array{what: string, count?: int, part?: string, percent?: int, minutes?: int}>
     */
    public static function of(array $points, int $step, array $limits, array $marks, ?array $was, int $from, int $to, string $zone): array
    {
        if ($points === []) {
            return [];
        }
        ksort($points);
        $said = [];
        $all = Point::merge(array_values($points));
        if ($limits['disk'] > 0 && $all['disk'] !== null && $all['disk'] >= 0.9 * $limits['disk']) {
            $said[] = ['what' => 'disk', 'percent' => (int) floor($all['disk'] / $limits['disk'] * 100)];
        }
        $crashes = count(array_filter($marks, fn (array $mark): bool => $mark['kind'] === 'crash'));
        if ($crashes > 0) {
            $said[] = ['what' => 'crash', 'count' => $crashes];
        }
        foreach (['memory', 'cpu'] as $name) {
            if (($full = self::full($points, $step, $name, $limits[$name], $to - $from, $zone)) !== null) {
                $said[] = $full;
            }
        }
        // Compared only when both times are known well enough.
        $wanted = ($to - $from) / 60 / 2;
        if ($was !== null && $was['n'] >= $wanted && $all['n'] >= $wanted && $was['on'] > 0 && $all['on'] > 0) {
            foreach (['players' => 2, 'cpu' => 10, 'memory' => 268_435_456] as $name => $least) {
                [$now, $then] = [$all[$name] ?? null, $was[$name] ?? null];
                if ($now !== null && $then !== null && $then > 0 && abs($now - $then) >= $least && ($now / $then >= self::MORE || $now / $then <= 1 / self::MORE)) {
                    $said[] = ['what' => $name.($now > $then ? '_more' : '_less'), 'percent' => (int) round(abs($now / $then - 1) * 100)];
                }
            }
        }
        // Only what is missing after the first value: before that, nobody was looking yet.
        $missing = intdiv($to - max($from, (int) array_key_first($points)), 60) - $all['n'];
        if ($missing >= max(10, ($to - $from) / 60 * 0.02)) {
            $said[] = ['what' => 'gap', 'minutes' => $missing];
        }

        return array_slice($said, 0, self::MOST);
    }

    /**
     * On how many days it was full for a while, and whether that was always at the same time of day.
     *
     * @param array<int, array<string, mixed>> $points
     * @return array{what: string, count?: int, part?: string, minutes?: int}|null
     */
    private static function full(array $points, int $step, string $name, float $limit, int $long, string $zone): ?array
    {
        if ($limit <= 0) {
            return null;
        }
        $spells = [];
        $begin = $last = null;
        $minutes = 0;
        $end = function () use (&$spells, &$begin, &$last, &$minutes): void {
            if ($begin !== null && $minutes >= self::LONG) {
                $spells[] = [intdiv($begin + $last, 2), $minutes];
            }
            $begin = null;
            $minutes = 0;
        };
        foreach ($points as $time => $point) {
            $full = $point['on'] > 0 && $point[$name] !== null && $point[$name] >= Fold::FULL * $limit;
            if ($begin !== null && (! $full || $time - $last > $step)) {
                $end();
            }
            if ($full) {
                $begin ??= $time;
                $last = $time;
                $minutes += $point['on'];
            }
        }
        $end();
        if ($spells === []) {
            return null;
        }
        if ($long <= 90_000) {
            return ['what' => "{$name}_minutes", 'minutes' => (int) array_sum(array_column($spells, 1))];
        }
        $days = $parts = [];
        foreach ($spells as [$middle]) {
            $here = CarbonImmutable::createFromTimestamp($middle, $zone);
            $days[$here->toDateString()] = true;
            $parts[['night', 'morning', 'afternoon', 'evening'][intdiv($here->hour, 6)]] = true;
        }

        return ['what' => $name, 'count' => count($days), 'part' => count($parts) === 1 ? (string) array_key_first($parts) : 'day'];
    }
}
