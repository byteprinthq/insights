<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Support\Facades\DB;

/** The table of the values. A strip is one row: the points of one server or node, in one step, for one stretch of time. */
final class Strips
{
    public const int SERVER = 1;

    public const int NODE = 2;

    public const int MINUTES = 1;

    public const int QUARTERS = 2;

    public const int HOURS = 3;

    /** Seconds of a point, and of a strip: 15 minutes, 96 quarters, 168 hours. */
    public const array STEP = [self::MINUTES => 60, self::QUARTERS => 900, self::HOURS => 3600];

    public const array LONG = [self::MINUTES => 900, self::QUARTERS => 86_400, self::HOURS => 604_800];

    private const int AT_ONCE = 200;

    /** Rows deleted in one go. The next go is in a minute. */
    public const int AWAY = 500;

    /** Writes one point for each of these, at the same time. @param array<string, string> $points packed, by "kind:about" */
    public static function put(int $step, int $time, array $points): void
    {
        $start = intdiv($time, self::LONG[$step]) * self::LONG[$step];
        $at = intdiv($time - $start, self::STEP[$step]) * Point::SIZE;
        foreach (array_chunk($points, self::AT_ONCE, true) as $some) {
            $old = [];
            if ($at > 0) {
                foreach ([self::SERVER, self::NODE] as $kind) {
                    $abouts = array_map(fn (string $key): int => (int) substr($key, 2), array_filter(array_keys($some), fn (string $key): bool => $key[0] === (string) $kind));
                    foreach ($abouts === [] ? [] : DB::table('insix_strips')->where(['kind' => $kind, 'step' => $step, 'start' => $start])->whereIn('about', $abouts)->get(['about', 'data']) as $row) {
                        $old["$kind:$row->about"] = $row->data;
                    }
                }
            }
            $rows = [];
            foreach ($some as $key => $point) {
                [$kind, $about] = explode(':', $key);
                $data = str_pad($old[$key] ?? '', $at, "\0");
                $rows[] = ['kind' => (int) $kind, 'about' => (int) $about, 'step' => $step, 'start' => $start, 'data' => substr($data, 0, $at).$point.substr($data, $at + Point::SIZE)];
            }
            DB::table('insix_strips')->upsert($rows, ['kind', 'about', 'step', 'start'], ['data']);
        }
    }

    /** Every strip that begins at this time, a few at once. @return iterable<array{string, string}> "kind:about" and its data */
    public static function of(int $step, int $start): iterable
    {
        $last = [0, 0];
        do {
            $rows = DB::table('insix_strips')->where(['step' => $step, 'start' => $start])->whereRaw('(kind, about) > (?, ?)', $last)->orderBy('kind')->orderBy('about')->limit(self::AT_ONCE)->get(['kind', 'about', 'data']);
            foreach ($rows as $row) {
                $last = [$row->kind, $row->about];
                yield ["$row->kind:$row->about", $row->data];
            }
        } while (count($rows) === self::AT_ONCE);
    }

    /**
     * The known points of one server or node, by their time.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function read(int $kind, int $about, int $step, int $from, int $to): array
    {
        $points = [];
        $rows = DB::table('insix_strips')->where(['kind' => $kind, 'about' => $about, 'step' => $step])->where('start', '>', $from - self::LONG[$step])->where('start', '<', $to)->orderBy('start')->get(['start', 'data']);
        foreach ($rows as $row) {
            foreach (self::points($row->data, $step, $row->start, $from, $to) as $time => $point) {
                $points[$time] = $point;
            }
        }

        return $points;
    }

    /** @return array<int, array<string, mixed>> by time */
    public static function points(string $data, int $step, int $start, int $from, int $to): array
    {
        $points = [];
        for ($slot = 0, $slots = intdiv(strlen($data), Point::SIZE); $slot < $slots; $slot++) {
            $time = $start + $slot * self::STEP[$step];
            if ($time >= $from && $time < $to && ($point = Point::unpack($data, $slot)) !== null) {
                $points[$time] = $point;
            }
        }

        return $points;
    }

    /** What is too old, a small part of it. Uses the index and is over at once when there is nothing. */
    public static function tidy(int $step, int $before): void
    {
        DB::table('insix_strips')->where('step', $step)->where('start', '<', $before - self::LONG[$step])->limit(self::AWAY)->delete();
    }

    /** What lies in the future after the clock was set back. */
    public static function after(int $time): void
    {
        foreach (self::STEP as $step => $seconds) {
            while (DB::table('insix_strips')->where('step', $step)->where('start', '>', $time)->limit(self::AWAY)->delete() === self::AWAY);
            $start = intdiv($time, self::LONG[$step]) * self::LONG[$step];
            $keep = intdiv($time - $start, $seconds) * Point::SIZE;
            DB::table('insix_strips')->where(['step' => $step, 'start' => $start])->whereRaw('LENGTH(data) > ?', [$keep])->update(['data' => DB::raw("SUBSTRING(data, 1, $keep)")]);
        }
    }
}
