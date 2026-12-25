<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Servers that are far too large or too small, and what would fit. From the days that are over and today, never from a single moment. */
final class Sizes
{
    public const int DAYS = 14;

    /** Days that have to be known, and hours it has to have run in them. */
    private const int LEAST = 7;

    private const int HOURS = 24;

    /** Minutes of a day something has to be full, and on how many days, before it counts as too small. */
    private const int FULL = 30;

    private const int OFTEN = 3;

    private const float MIB = 1_048_576;

    /** What the last days of the servers come to, one row for each. */
    public static function query(int $now): Builder
    {
        return DB::table('insix_days')->where('day', '>', Fold::day($now - self::DAYS * 86_400))->groupBy('server_id')
            ->selectRaw('server_id, COUNT(*) as days, SUM(`on`) as ran, MAX(memory_most) as memory, MAX(cpu_high) as cpu, MAX(disk) as disk, SUM(memory_full >= ?) as memory_full, SUM(cpu_full >= ?) as cpu_full', [self::FULL, self::FULL]);
    }

    /**
     * @param object $use a row of query()
     * @param object $server with cpu (percent), memory and disk (MiB), 0 means no limit
     * @return list<array{what: string, way: 'large'|'small', now: int, then: int, used: float, days: int}> now and then in percent or MiB, used in percent or bytes
     */
    public static function advice(object $use, object $server): array
    {
        if ($use->days < self::LEAST || $use->ran < self::HOURS * 60) {
            return [];
        }
        $advice = [];
        $say = function (string $what, string $way, float $then, float $used, int $days) use (&$advice, $server): void {
            $advice[] = ['what' => $what, 'way' => $way, 'now' => (int) $server->{$what}, 'then' => (int) $then, 'used' => $used, 'days' => $days];
        };
        $up = fn (float $value, int $step): float => ceil($value / $step) * $step;
        if ($server->memory > 0 && $use->memory !== null) {
            $fits = max(512, $up($use->memory / self::MIB * 1.25, 256));
            if ($use->memory_full >= self::OFTEN) {
                $say('memory', 'small', $up($server->memory * 1.5, 256), $use->memory, (int) $use->memory_full);
            } elseif ($server->memory >= 2 * $fits && $server->memory - $fits >= 1024) {
                $say('memory', 'large', $fits, $use->memory, (int) $use->days);
            }
        }
        if ($server->cpu > 0 && $use->cpu !== null) {
            $fits = max(50, $up($use->cpu * 1.5, 25));
            if ($use->cpu_full >= self::OFTEN) {
                $say('cpu', 'small', $up($server->cpu * 1.5, 25), $use->cpu, (int) $use->cpu_full);
            } elseif ($server->cpu >= 2 * $fits && $server->cpu - $fits >= 100) {
                $say('cpu', 'large', $fits, $use->cpu, (int) $use->days);
            }
        }
        if ($server->disk > 0 && $use->disk !== null) {
            $used = $use->disk / self::MIB;
            $fits = max(1024, $up($used * 2, 1024));
            if ($used >= 0.9 * $server->disk) {
                $say('disk', 'small', $up($server->disk * 1.5, 1024), $use->disk, (int) $use->days);
            } elseif ($server->disk >= 4 * $fits && $server->disk - $fits >= 10_240) {
                $say('disk', 'large', $fits, $use->disk, (int) $use->days);
            }
        }

        return $advice;
    }
}
