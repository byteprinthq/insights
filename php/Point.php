<?php

declare(strict_types=1);

namespace Insights;

/**
 * What is known about a stretch of time: a minute, a quarter of an hour, an hour or more. In the database it is 36 bytes, and 36 zeros mean that nothing
 * is known. A value nobody knows is null here and never 0.
 *
 * n: minutes that are known; on: minutes it ran; cpu, memory: average while it ran; cpu_most, memory_most: highest; disk: last; rx, tx: bytes in this time;
 * players: average; players_most: highest. cpu is in percent of one thread, sizes are in bytes.
 *
 * @phpstan-type P array{n: int, on: int, cpu: float|null, cpu_most: float|null, memory: float|null, memory_most: float|null, disk: float|null, rx: float|null, tx: float|null, players: float|null, players_most: int|null}
 */
final class Point
{
    public const int SIZE = 36;

    private const int NOBODY_KNOWS = 65535;

    private const array FLOATS = ['cpu', 'cpu_most', 'memory', 'memory_most', 'disk', 'rx', 'tx'];

    /** @param P $point */
    public static function pack(array $point): string
    {
        $players = $point['players'] === null ? self::NOBODY_KNOWS : (int) min(65534, round($point['players'] * 10));

        return pack('vvgggggggvv', min(65535, $point['n']), min(65535, $point['on']), ...array_map(fn (string $name): float => $point[$name] ?? NAN, self::FLOATS), ...[$players, $point['players_most'] === null ? self::NOBODY_KNOWS : min(65534, $point['players_most'])]);
    }

    /** @return P|null null when nothing is known */
    public static function unpack(string $data, int $slot = 0): ?array
    {
        $part = substr($data, $slot * self::SIZE, self::SIZE);
        if (strlen($part) < self::SIZE || $part[0] === "\0" && $part[1] === "\0") {
            return null;
        }
        $point = unpack('vn/von/gcpu/gcpu_most/gmemory/gmemory_most/gdisk/grx/gtx/vplayers/vplayers_most', $part);
        foreach (self::FLOATS as $name) {
            if (is_nan($point[$name])) {
                $point[$name] = null;
            }
        }
        $point['players'] = $point['players'] === self::NOBODY_KNOWS ? null : $point['players'] / 10;
        $point['players_most'] = $point['players_most'] === self::NOBODY_KNOWS ? null : $point['players_most'];

        return $point;
    }

    /** Several stretches of time become one. @param array<int, P> $points in order @return P|null */
    public static function merge(array $points): ?array
    {
        if ($points === []) {
            return null;
        }
        $n = array_sum(array_column($points, 'n'));
        $on = array_sum(array_column($points, 'on'));

        return [
            'n' => $n, 'on' => $on,
            'cpu' => self::average($points, 'cpu', $on > 0 ? 'on' : 'n'), 'cpu_most' => self::most($points, 'cpu_most'),
            'memory' => self::average($points, 'memory', $on > 0 ? 'on' : 'n'), 'memory_most' => self::most($points, 'memory_most'),
            'disk' => self::known($points, 'disk') === [] ? null : array_slice(self::known($points, 'disk'), -1)[0],
            'rx' => self::sum($points, 'rx'), 'tx' => self::sum($points, 'tx'),
            'players' => self::average($points, 'players', 'n'), 'players_most' => self::most($points, 'players_most'),
        ];
    }

    /** @param array<int, P> $points @return list<float|int> */
    private static function known(array $points, string $name): array
    {
        return array_values(array_filter(array_column($points, $name), fn (mixed $value): bool => $value !== null));
    }

    /** @param array<int, P> $points */
    private static function most(array $points, string $name): float|int|null
    {
        $known = self::known($points, $name);

        return $known === [] ? null : max($known);
    }

    /** @param array<int, P> $points */
    private static function sum(array $points, string $name): ?float
    {
        $known = self::known($points, $name);

        return $known === [] ? null : (float) array_sum($known);
    }

    /** @param array<int, P> $points */
    private static function average(array $points, string $name, string $weight): ?float
    {
        $sum = $weights = 0;
        foreach ($points as $point) {
            if ($point[$name] !== null) {
                $sum += $point[$name] * $point[$weight];
                $weights += $point[$weight];
            }
        }

        return $weights > 0 ? $sum / $weights : null;
    }
}
