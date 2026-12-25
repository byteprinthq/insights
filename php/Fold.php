<?php

declare(strict_types=1);

namespace Insights;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Minutes become quarters of an hour, those become hours and days. Always counted anew from the finer values, so doing it twice changes nothing, and
 * what was begun and not finished is done again by the next look.
 */
final class Fold
{
    /** Quarters and hours in one look. After a standstill the rest follows in the next minutes; until then pages read the finer values. */
    private const int MOST = 4;

    /** From this part of its limit on, something counts as full. */
    public const float FULL = 0.95;

    public static function upTo(int $minute): void
    {
        $end = intdiv($minute, 900) * 900;
        $from = State::get('quarters') ?? 0;
        if ($from < $end) {
            $starts = DB::table('insix_strips')->where('step', Strips::MINUTES)->where('start', '>=', $from)->where('start', '<', $end)->distinct()->orderBy('start')->limit(self::MOST)->pluck('start');
            foreach ($starts as $start) {
                self::quarter((int) $start);
                State::set('quarters', $start + 900);
            }
            if (count($starts) < self::MOST) {
                State::set('quarters', $end);
            }
        }
        $end = intdiv(State::get('quarters') ?? 0, 3600) * 3600;
        $from = State::get('hours') ?? 0;
        if ($from < $end) {
            // Only hours of days that have something in them: a standstill of a week costs nothing.
            $days = DB::table('insix_strips')->where('step', Strips::QUARTERS)->where('start', '>', $from - 86_400)->where('start', '<', $end)->distinct()->orderBy('start')->pluck('start');
            $hours = [];
            foreach ($days as $day) {
                array_push($hours, ...array_filter(range((int) $day, $day + 82_800, 3600), fn (int $hour): bool => $hour >= $from && $hour < $end));
            }
            foreach (array_slice($hours, 0, self::MOST) as $hour) {
                self::hour($hour);
                State::set('hours', $hour + 3600);
            }
            if (count($hours) <= self::MOST) {
                State::set('hours', $end);
            }
        }
    }

    private static function quarter(int $start): void
    {
        self::write(Strips::QUARTERS, $start, (function () use ($start): iterable {
            foreach (Strips::of(Strips::MINUTES, $start) as [$key, $data]) {
                yield $key => Strips::points($data, Strips::MINUTES, $start, $start, $start + 900);
            }
        })());
    }

    private static function hour(int $start): void
    {
        $day = intdiv($start, 86_400) * 86_400;
        self::write(Strips::HOURS, $start, (function () use ($day, $start): iterable {
            foreach (Strips::of(Strips::QUARTERS, $day) as [$key, $data]) {
                yield $key => Strips::points($data, Strips::QUARTERS, $day, $start, $start + 3600);
            }
        })());
        // An hour lies in two days where the time zone is half an hour off.
        foreach (array_unique([self::day($start), self::day($start + 3599)]) as $date) {
            self::date($date);
        }
    }

    /** @param iterable<string, array<int, array<string, mixed>>> $all */
    private static function write(int $step, int $time, iterable $all): void
    {
        $ready = [];
        foreach ($all as $key => $points) {
            if (($point = Point::merge($points)) !== null) {
                $ready[$key] = Point::pack($point);
            }
            if (count($ready) === 200) {
                Strips::put($step, $time, $ready);
                $ready = [];
            }
        }
        if ($ready !== []) {
            Strips::put($step, $time, $ready);
        }
    }

    /** The day of this time in the time zone of the panel. */
    public static function day(int $time): string
    {
        return CarbonImmutable::createFromTimestamp($time, config('app.timezone'))->toDateString();
    }

    /** One day of every server, from its quarters. A day has 92 or 100 of them when the clocks change. */
    private static function date(string $date): void
    {
        $from = CarbonImmutable::parse($date, config('app.timezone'))->startOfDay();
        [$start, $end] = [$from->getTimestamp(), $from->addDay()->startOfDay()->getTimestamp()];
        $crashes = DB::table('insix_marks')->where('kind', 'crash')->where('at', '>=', $start)->where('at', '<', $end)->groupBy('server_id')->selectRaw('server_id, COUNT(*) as many')->pluck('many', 'server_id');
        DB::table('servers')->select(['id', 'cpu', 'memory'])->orderBy('id')->chunkById(50, function ($servers) use ($date, $start, $end, $crashes): void {
            $points = [];
            foreach (DB::table('insix_strips')->where(['kind' => Strips::SERVER, 'step' => Strips::QUARTERS])->whereIn('about', $servers->pluck('id'))->where('start', '>', $start - 86_400)->where('start', '<', $end)->orderBy('start')->get(['about', 'start', 'data']) as $row) {
                $points[$row->about] = ($points[$row->about] ?? []) + Strips::points($row->data, Strips::QUARTERS, $row->start, $start, $end);
            }
            $rows = [];
            foreach ($servers as $server) {
                if (($points[$server->id] ?? []) !== []) {
                    $rows[] = ['server_id' => $server->id, 'day' => $date] + self::one($points[$server->id], $server, (int) ($crashes[$server->id] ?? 0));
                }
            }
            if ($rows !== []) {
                DB::table('insix_days')->upsert($rows, ['server_id', 'day']);
            }
        });
    }

    /** @param array<int, array<string, mixed>> $points @return array<string, mixed> */
    private static function one(array $points, object $server, int $crashes): array
    {
        $all = Point::merge($points);
        $on = array_filter($points, fn (array $point): bool => $point['on'] > 0);
        $full = fn (string $name, float $limit): int => $limit <= 0 ? 0 : (int) array_sum(array_map(fn (array $point): int => $point[$name] !== null && $point[$name] >= self::FULL * $limit ? $point['on'] : 0, $on));

        return [
            'known' => $all['n'], 'on' => $all['on'], 'cpu' => $all['cpu'], 'cpu_high' => self::high($on, 'cpu'), 'cpu_most' => $all['cpu_most'],
            'memory' => $all['memory'], 'memory_high' => self::high($on, 'memory'), 'memory_most' => $all['memory_most'], 'disk' => $all['disk'], 'rx' => $all['rx'], 'tx' => $all['tx'],
            'players' => $all['players'], 'players_most' => $all['players_most'],
            'cpu_full' => $full('cpu', $server->cpu), 'memory_full' => $full('memory', $server->memory * 1_048_576), 'crashes' => min(65_535, $crashes),
        ];
    }

    /** 95 of 100 quarters are not above this: what it needs, without the one moment that counts for nothing. @param array<int, array<string, mixed>> $points */
    private static function high(array $points, string $name): ?float
    {
        $known = array_values(array_filter(array_column($points, $name), fn (mixed $value): bool => $value !== null));
        sort($known);

        return $known === [] ? null : (float) $known[(int) ceil(count($known) * 0.95) - 1];
    }
}
