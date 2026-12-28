<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Support\Facades\DB;

/**
 * Figures that Insights does not collect itself: other extensions hand them in (docs/for-extensions.md), or the game is asked (Measure). Every value goes
 * into two rows at once, one of five minutes and one of hours, so nothing has to be put together later and no job runs for it.
 *
 * A point is 14 bytes: how many values it was made of, their average, the lowest and the highest.
 */
final class Kept
{
    /** These have words and a place of their own in Insights. */
    public const array KNOWN = ['people', 'ticks', 'frames', 'chunks', 'entities'];

    private const string PEOPLE = 'people';

    /** One of ours, or "extension:name" for anything else. */
    private const string NAME = '/^(?:people|ticks|frames|chunks|entities|[a-z][a-z0-9-]{1,31}:[a-z][a-z0-9_]{0,23})$/D';

    /** Names of other extensions for one server. More are not taken; the five known ones always have room. */
    public const int MOST = 12;

    public const float LARGEST = 1e12;

    /** Seconds until the same name is taken again. */
    private const int APART = 50;

    private const int SIZE = 14;

    private const int FINE = 1;

    private const int HOURS = 2;

    private const array STEP = [self::FINE => 300, self::HOURS => 3600];

    /** Seconds of a row: a day, a week. */
    private const array LONG = [self::FINE => 86_400, self::HOURS => 604_800];

    /** Seconds the five minutes are kept. */
    private const int NEAR = 691_200;

    /** Days the hours are kept, or fewer if the owner keeps everything for less. */
    private const int DAYS = 90;

    /** Older than this a value is not shown as the one of now. */
    public const int FRESH = 700;

    /** @param array<array-key, mixed> $figures by name @return int how many were taken */
    public static function keep(int $server, array $figures, int $time): int
    {
        $good = [];
        foreach ($figures as $name => $value) {
            if (is_string($name) && (is_int($value) || is_float($value) && is_finite($value)) && $value >= 0 && $value <= self::LARGEST && preg_match(self::NAME, $name) === 1) {
                $good[$name] = (float) $value;
            }
        }

        return $good === [] ? 0 : DB::transaction(fn (): int => self::write($server, $good, $time), 3);
    }

    /** @param array<string, float> $figures */
    private static function write(int $server, array $figures, int $time): int
    {
        $known = DB::table('insix_names')->where('server_id', $server)->lockForUpdate()->get(['id', 'name', 'seen'])->keyBy('name');
        $values = [];
        foreach ($figures as $name => $value) {
            $one = $known->get($name);
            if ($one === null) {
                if (! in_array($name, self::KNOWN, true) && $known->keys()->diff(self::KNOWN)->count() >= self::MOST) {
                    continue;
                }
                $id = DB::table('insix_names')->insertGetId(['server_id' => $server, 'name' => $name, 'seen' => $time, 'value' => $value]);
                $known->put($name, (object) ['id' => $id]);
                $values[$id] = $value;
            } elseif ($time < $one->seen || $time - $one->seen >= self::APART) {
                $values[$one->id] = $value;
            }
        }
        if ($values === []) {
            return 0;
        }
        foreach ($values as $id => $value) {
            DB::table('insix_names')->where('id', $id)->update(['seen' => $time, 'value' => $value]);
        }
        // People go into the values of the server itself with the next look (Collect), so every page and list of Insights has them.
        $taken = count($values);
        unset($values[$known->get(self::PEOPLE)->id ?? 0]);
        $rows = [];
        foreach (self::STEP as $step => $seconds) {
            $start = intdiv($time, self::LONG[$step]) * self::LONG[$step];
            $at = intdiv($time - $start, $seconds) * self::SIZE;
            $old = DB::table('insix_figures')->whereIn('name_id', array_keys($values))->where(['step' => $step, 'start' => $start])->pluck('data', 'name_id');
            foreach ($values as $id => $value) {
                $data = str_pad($old[$id] ?? '', $at + self::SIZE, "\0");
                [$n, $average, $low, $high] = self::point($data, intdiv($at, self::SIZE)) ?? [0, 0.0, $value, $value];
                $n = min(60_000, $n);
                $point = pack('vggg', $n + 1, ($average * $n + $value) / ($n + 1), min($low, $value), max($high, $value));
                $rows[] = ['name_id' => $id, 'step' => $step, 'start' => $start, 'data' => substr_replace($data, $point, $at, self::SIZE)];
            }
        }
        DB::table('insix_figures')->upsert($rows, ['name_id', 'step', 'start'], ['data']);

        return $taken;
    }

    /** @return array{int, float, float, float}|null values, average, lowest, highest */
    private static function point(string $data, int $slot): ?array
    {
        $one = unpack('vn/ga/gl/gh', $data, $slot * self::SIZE);

        return $one['n'] === 0 ? null : [$one['n'], $one['a'], $one['l'], $one['h']];
    }

    /** The names of a server that have a value since then. @return array<string, object> by name: id, seen, value */
    public static function names(int $server, int $since): array
    {
        return DB::table('insix_names')->where('server_id', $server)->where('seen', '>=', $since)->where('name', '!=', self::PEOPLE)->orderBy('name')->get(['id', 'name', 'seen', 'value'])->keyBy('name')->all();
    }

    /** How many people each server has, where somebody hands that in. @return array<int, array{int, int}> people and when, by server */
    public static function people(int $time): array
    {
        return DB::table('insix_names')->where('name', self::PEOPLE)->where('seen', '>', $time - 7 * 86_400)->get(['server_id', 'value', 'seen'])
            ->mapWithKeys(fn (object $one): array => [$one->server_id => [(int) round($one->value), $one->seen]])->all();
    }

    /**
     * Values from one time to another in steps of this width, at least five minutes; an hour where the five minutes are gone.
     *
     * @param  list<int>  $ids
     * @return array{int, array<int, array<int, array{int, float, float, float}>>} the width, and by id and time
     */
    public static function read(array $ids, int $from, int $to, int $width, int $now): array
    {
        $step = $width < 3600 && $from >= $now - self::NEAR ? self::FINE : self::HOURS;
        $width = max(intdiv($width + self::STEP[$step] - 1, self::STEP[$step]), 1) * self::STEP[$step];
        $found = array_fill_keys($ids, []);
        $rows = $ids === [] ? [] : DB::table('insix_figures')->whereIn('name_id', $ids)->where('step', $step)->where('start', '>', $from - self::LONG[$step])->where('start', '<', $to)->orderBy('start')->get();
        foreach ($rows as $row) {
            for ($slot = 0, $slots = intdiv(strlen($row->data), self::SIZE); $slot < $slots; $slot++) {
                $time = $row->start + $slot * self::STEP[$step];
                if ($time + self::STEP[$step] <= $from || $time >= $to || ($point = self::point($row->data, $slot)) === null) {
                    continue;
                }
                $at = intdiv($time, $width) * $width;
                $found[$row->name_id][$at] = self::together($found[$row->name_id][$at] ?? null, $point);
            }
        }

        return [$width, $found];
    }

    /** @param array{int, float, float, float}|null $one @param array{int, float, float, float} $two @return array{int, float, float, float} */
    public static function together(?array $one, array $two): array
    {
        $n = ($one[0] ?? 0) + $two[0];

        return $one === null ? $two : [$n, ($one[0] * $one[1] + $two[0] * $two[1]) / $n, min($one[2], $two[2]), max($one[3], $two[3])];
    }

    /**
     * What a figure of another extension is called: resources/lang/<language>/insights.php of that extension, by the name. Null: there is no word for it.
     * The language is asked for by name, because the panel sets it for its pages only, never for its client API.
     */
    public static function label(string $name, ?string $language): ?string
    {
        [$extension, $short] = explode(':', $name) + [1 => ''];
        $key = "ext-$extension::insights.$short";
        $said = $short === '' ? null : trans($key, [], $language);

        return is_string($said) && $said !== $key ? mb_substr($said, 0, 60) : null;
    }

    /** What is too old, a small part of it, together with the rest of Insights. */
    public static function tidy(int $minute, int $days): void
    {
        foreach ([self::FINE => self::NEAR, self::HOURS => min($days, self::DAYS) * 86_400] as $step => $kept) {
            DB::table('insix_figures')->where('step', $step)->where('start', '<', $minute - $kept - self::LONG[$step])->limit(Strips::AWAY)->delete();
        }
    }

    /** Every night: names nobody handed in for so long that nothing of them is left, and those of servers that are gone. */
    public static function sweep(int $time): void
    {
        DB::table('insix_names')->where(fn ($query) => $query->where('seen', '<', $time - (self::DAYS + 8) * 86_400)->orWhereNotIn('server_id', DB::table('servers')->select('id')))->limit(5000)->delete();
        DB::table('insix_figures')->whereNotIn('name_id', DB::table('insix_names')->select('id'))->limit(20_000)->delete();
    }

    public static function forget(int $server): void
    {
        DB::table('insix_figures')->whereIn('name_id', DB::table('insix_names')->where('server_id', $server)->select('id'))->delete();
        DB::table('insix_names')->where('server_id', $server)->delete();
    }

    /** What lies in the future after the clock was set back. */
    public static function after(int $time): void
    {
        foreach (self::STEP as $step => $seconds) {
            DB::table('insix_figures')->where('step', $step)->where('start', '>', $time)->delete();
            $start = intdiv($time, self::LONG[$step]) * self::LONG[$step];
            $keep = intdiv($time - $start, $seconds) * self::SIZE;
            DB::table('insix_figures')->where(['step' => $step, 'start' => $start])->whereRaw('LENGTH(data) > ?', [$keep])->update(['data' => DB::raw("SUBSTRING(data, 1, $keep)")]);
        }
        DB::table('insix_names')->where('seen', '>', $time)->update(['seen' => $time]);
    }
}
