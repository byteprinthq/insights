<?php

declare(strict_types=1);

namespace Insights;

use DateTimeImmutable;
use DateTimeZone;

/** The hours of the week: when a server is full and when it is empty, from the hours that are kept anyway. */
final class Heat
{
    private const int WEEKS = 4;

    public const array KINDS = ['people' => 'players', 'processor' => 'cpu'];

    /**
     * In the time zone of the reader, whose clock may have changed in between. A week has 168 cells, each an average of the last four weeks.
     *
     * @return array{what: string, from: int, weeks: int, most: float, cells: list<float|null>, hours: int} cells from Monday 00:00; null: nothing is known
     */
    public static function of(int $server, string $what, string $zone, int $now): array
    {
        $field = self::KINDS[$what];
        $from = intdiv($now, 3600) * 3600 - self::WEEKS * 604_800;
        $points = Past::points(Strips::SERVER, $server, Strips::HOURS, $from, $now);
        $zone = new DateTimeZone($zone);
        $sums = $counts = array_fill(0, 168, 0);
        $first = null;
        foreach ($points as $time => $point) {
            if ($point[$field] === null) {
                continue;
            }
            $first = min($first ?? $time, $time);
            $at = (new DateTimeImmutable("@$time"))->setTimezone($zone);
            $cell = ((int) $at->format('N') - 1) * 24 + (int) $at->format('G');
            // An hour of which only some minutes are known counts for that much.
            $sums[$cell] += $point[$field] * $point['n'];
            $counts[$cell] += $point['n'];
        }
        $cells = array_map(fn (float|int $sum, int $count): ?float => $count === 0 ? null : round($sum / $count, 2), $sums, $counts);

        return ['what' => $what, 'from' => $first ?? $from, 'weeks' => self::WEEKS, 'most' => max([0.0, ...array_filter($cells, fn (?float $one): bool => $one !== null)]), 'cells' => $cells, 'hours' => count(array_filter($counts))];
    }
}
