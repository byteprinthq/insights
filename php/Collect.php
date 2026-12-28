<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Node;

/**
 * Every minute: one question to each node answers for all of its servers. A node that does not answer leaves a gap, and so does a server its node does not
 * know. Nothing here runs twice for one minute, however often it is started.
 */
final class Collect
{
    /** Without a break for this long, the clock is believed and old rows are deleted. A clock that ran ahead for a moment deletes nothing. */
    private const int TRUSTED = 21_600;

    /** Seconds the clock may go back before it counts as set back. */
    private const int BACK = 120;

    /** Whether there is anything to ask for. */
    public static function waits(): bool
    {
        return rescue(fn (): bool => DB::table('servers')->exists() && DB::table('insix_state')->where('name', 'last')->where('value', intdiv(time(), 60) * 60)->doesntExist(), false, false);
    }

    public static function now(): void
    {
        $lock = Cache::lock('insights:look', 110);
        if (! $lock->get()) {
            return;
        }
        try {
            self::look(time());
        } finally {
            $lock->release();
        }
    }

    public static function look(int $time): void
    {
        $minute = intdiv($time, 60) * 60;
        $last = State::get('last');
        if ($last !== null && $minute <= $last) {
            if ($last - $minute < self::BACK) {
                return;
            }
            self::back($minute);
            $last = null;
        }
        if ($last === null || $minute - $last > 600) {
            State::set('since', $minute);
        }
        $nodes = Node::query()->get()->keyBy('id');
        $known = DB::table('insix_nodes')->get()->keyBy('node_id');
        $servers = self::servers();
        $handed = Kept::people($time);
        $points = $filled = [];
        foreach (Ask::servers($nodes) as $id => $answers) {
            $points += self::node($nodes[$id], $answers, $servers[$id] ?? [], $known->get($id), $time, $minute, $filled, $handed);
        }
        // The earlier minutes first: the first minute of a strip is written as all of it.
        ksort($filled);
        foreach ($filled as $at => $some) {
            Strips::put(Strips::MINUTES, $at, $some);
        }
        Strips::put(Strips::MINUTES, $minute, $points);
        State::set('last', $minute);
        unset($points, $servers);
        self::threads($nodes, $time);
        Fold::upTo($minute);
        if ($minute - (State::get('since') ?? $minute) >= self::TRUSTED) {
            self::tidy($minute);
        }
        rescue(fn () => Measure::due($time));
    }

    /**
     * @param array<string, array<string, mixed>> $answers
     * @param array<string, object> $servers those the panel has on this node, by uuid
     * @param array<int, array<string, string>> $filled packed points of the minutes without a look, by time
     * @param array<int, array{int, int}> $handed people handed in by other extensions, and when
     * @return array<string, string> packed points, by "kind:about"
     */
    private static function node(Node $node, array $answers, array $servers, ?object $known, int $time, int $minute, array &$filled, array $handed): array
    {
        $before = $known !== null && $time > $known->seen && $time - $known->seen <= Happened::BLIND ? (int) $known->seen : null;
        $was = $known === null ? [] : (array) json_decode($known->last, true);
        $last = $readings = $grown = $between = $marks = [];
        foreach ($servers as $uuid => $server) {
            $now = Reading::of($answers[$uuid] ?? null, $time);
            if ($now === null) {
                continue;
            }
            $old = is_array($was[$uuid] ?? null) ? $was[$uuid] : null;
            [$seen, $told, $anew] = Happened::of($old, $now, $time, $before);
            foreach ($told as [$kind, $at]) {
                $marks[] = [$server->id, $kind, $at];
            }
            // Suspended or being installed: the panel itself ended it.
            if ($server->status !== null && isset($seen['out'])) {
                $seen['said'] = true;
            }
            // The minutes this traffic went through: this one, and those without a look. A server that started anew counted from its start.
            $minutes = $before === null || $anew ? 1 : max(1, intdiv($minute - intdiv($before, 60) * 60, 60));
            $seconds = $before === null ? 60 : $time - ($anew ? (int) $now['started'] : $before);
            $last[$uuid] = $seen + ($anew ? array_intersect_key((array) $old, ['ph' => 1, 'pk' => 1]) : array_intersect_key((array) $old, ['p' => 1, 'pa' => 1, 'pw' => 1, 'ph' => 1, 'pk' => 1]));
            foreach (['rx' => 'cx', 'tx' => 'cy'] as $name => $carry) {
                $counted = $before === null || $old === null ? null : Reading::grown($old[$name] ?? null, $now[$name], $anew);
                [$grown[$uuid][$name], $rest] = Traffic::share($counted, (float) ($old[$carry] ?? 0), $minutes, $seconds);
                if ($rest > 0) {
                    $last[$uuid][$carry] = $rest;
                }
            }
            $between[$uuid] = $minutes - 1;
            $readings[$uuid] = $now;
        }
        array_push($marks, ...rescue(function () use (&$last, $servers, $node, $time): array {
            return Ended::clear($last, $servers, $node, $time);
        }, []));
        // By reference: an arrow function would hand over a copy, and what was answered would be lost.
        rescue(function () use (&$last, $servers, $node, $time, $handed): void {
            // A game whose people somebody hands in is not asked for them.
            $rest = array_filter($last, fn (string $uuid): bool => $time - ($handed[$servers[$uuid]->id][1] ?? 0) > Kept::FRESH, ARRAY_FILTER_USE_KEY);
            Asked::players($rest, $servers, $node, $time);
            $last = $rest + $last;
        });

        $points = $all = $missed = [];
        foreach ($readings as $uuid => $now) {
            $on = $now['state'] !== 'offline';
            $seen = $last[$uuid];
            // Nobody plays on a server that is off, but only a game that ever answered has a number of players at all.
            $players = ! $on ? (isset($seen['pk']) && Settings::players() ? 0 : null) : (isset($seen['p']) && $time - $seen['pa'] <= Players::FRESH ? $seen['p'] : null);
            [$count, $at] = $handed[$servers[$uuid]->id] ?? [null, 0];
            if ($count !== null) {
                // Not the number from before it started anew.
                $players = ! $on ? 0 : ($time - $at <= Kept::FRESH && $at >= ($seen['b'] ?? 0) ? $count : $players);
            }
            $all[$uuid] = $point = [
                'n' => 1, 'on' => $on ? 1 : 0, 'cpu' => $now['cpu'], 'cpu_most' => $now['cpu'], 'memory' => $now['memory'], 'memory_most' => $now['memory'], 'disk' => $now['disk'],
                'rx' => $grown[$uuid]['rx'], 'tx' => $grown[$uuid]['tx'], 'players' => $players, 'players_most' => $players,
            ];
            $points[Strips::SERVER.':'.$servers[$uuid]->id] = Point::pack($point);
            // A minute without a look: nothing is known of it but what the counter tells.
            for ($back = 1; $back <= $between[$uuid] && ($point['rx'] !== null || $point['tx'] !== null); $back++) {
                $missed[$minute - $back * 60][$uuid] = ['on' => $on ? 1 : 0, 'cpu' => null, 'cpu_most' => null, 'memory' => null, 'memory_most' => null, 'disk' => null, 'players' => null, 'players_most' => null] + $point;
            }
        }
        foreach ($missed as $at => $some) {
            foreach ($some as $uuid => $point) {
                $filled[$at][Strips::SERVER.':'.$servers[$uuid]->id] = Point::pack($point);
            }
            $filled[$at][Strips::NODE.':'.$node->id] = Point::pack(self::together($some));
        }
        $points[Strips::NODE.':'.$node->id] = Point::pack(self::together($all));
        DB::table('insix_nodes')->upsert([['node_id' => $node->id, 'seen' => $time, 'last' => (string) json_encode($last, JSON_PARTIAL_OUTPUT_ON_ERROR)]], ['node_id'], ['seen', 'last']);
        foreach ($marks as [$server, $kind, $at]) {
            Marks::add($server, $kind, $at);
        }

        return $points;
    }

    /** All servers of a node as one. @param array<string, array<string, mixed>> $all @return array<string, mixed> */
    private static function together(array $all): array
    {
        $sum = function (string $name) use ($all): float|int|null {
            $known = array_filter(array_column($all, $name), fn (mixed $value): bool => $value !== null);

            return $known === [] && $all !== [] ? null : array_sum($known);
        };
        [$cpu, $memory, $players] = [$sum('cpu'), $sum('memory'), $sum('players')];

        return ['n' => 1, 'on' => 1, 'cpu' => $cpu, 'cpu_most' => $cpu, 'memory' => $memory, 'memory_most' => $memory, 'disk' => $sum('disk'), 'rx' => $sum('rx'), 'tx' => $sum('tx'), 'players' => $players, 'players_most' => $players === null ? null : (int) $players];
    }

    /** @return array<int, array<string, object>> by node and uuid */
    private static function servers(): array
    {
        $servers = [];
        $rows = DB::table('servers')->leftJoin('eggs', 'eggs.id', '=', 'servers.egg_id')->leftJoin('eggs as above', 'above.id', '=', 'eggs.config_from')->leftJoin('allocations', 'allocations.id', '=', 'servers.allocation_id')
            ->get(['servers.id', 'servers.uuid', 'servers.node_id', 'servers.status', 'servers.startup', 'allocations.ip', 'allocations.ip_alias', 'allocations.port', DB::raw('COALESCE(eggs.config_stop, above.config_stop) as config_stop')]);
        foreach ($rows as $row) {
            $servers[$row->node_id][$row->uuid] = $row;
        }

        return $servers;
    }

    /** The threads of the processors, once a day. @param \Illuminate\Support\Collection<int, Node> $nodes */
    private static function threads($nodes, int $time): void
    {
        $due = DB::table('insix_nodes')->where('seen', $time)->where(fn ($query) => $query->where('threads_at', '<', $time - 86_400)->orWhere('threads_at', '>', $time))->limit(10)->pluck('node_id');
        if ($due->isNotEmpty()) {
            DB::table('insix_nodes')->whereIn('node_id', $due)->update(['threads_at' => $time]);
            foreach (Ask::threads($nodes->only($due->all())) as $id => $threads) {
                DB::table('insix_nodes')->where('node_id', $id)->update(['threads' => $threads]);
            }
        }
    }

    /** The clock was set back: what lies in the future was written with a wrong time. */
    private static function back(int $minute): void
    {
        Strips::after($minute);
        Kept::after($minute);
        DB::table('insix_marks')->where('at', '>', $minute)->delete();
        DB::table('insix_days')->where('day', '>', Fold::day($minute))->delete();
        foreach (['quarters' => 900, 'hours' => 3600] as $name => $long) {
            State::set($name, min(State::get($name) ?? $minute, intdiv($minute, $long) * $long));
        }
    }

    private static function tidy(int $minute): void
    {
        $days = Settings::days();
        Strips::tidy(Strips::MINUTES, $minute - Past::MINUTES);
        Strips::tidy(Strips::QUARTERS, $minute - Past::QUARTERS);
        Strips::tidy(Strips::HOURS, $minute - $days * 86_400);
        DB::table('insix_days')->where('day', '<', Fold::day($minute - $days * 86_400))->limit(Strips::AWAY)->delete();
        Marks::tidy($minute - $days * 86_400);
        Kept::tidy($minute, $days);
    }

    /** Every night: what belongs to servers and nodes that are gone, if nobody told us that they went. */
    public static function sweep(): void
    {
        foreach ([[Strips::SERVER, 'servers'], [Strips::NODE, 'nodes']] as [$kind, $table]) {
            $gone = DB::table('insix_strips')->where('kind', $kind)->whereNotIn('about', DB::table($table)->select('id'))->distinct()->limit(100)->pluck('about');
            $gone->each(fn (int $id) => self::forget($kind, $id));
        }
        foreach (['days', 'marks'] as $table) {
            DB::table("insix_$table")->whereNotIn('server_id', DB::table('servers')->select('id'))->limit(20_000)->delete();
        }
        DB::table('insix_asked')->whereNotIn('server_id', DB::table('servers')->select('id'))->delete();
        Kept::sweep(time());
        DB::table('insix_nodes')->whereNotIn('node_id', DB::table('nodes')->select('id'))->delete();
    }

    public static function forget(int $kind, int $id): void
    {
        // While the extension is being installed or removed its files can be there without its tables; a server deleted in that moment has nothing here.
        if (! Schema::hasTable('insix_strips')) {
            return;
        }
        DB::table('insix_strips')->where(['kind' => $kind, 'about' => $id])->delete();
        if ($kind === Strips::NODE) {
            DB::table('insix_nodes')->where('node_id', $id)->delete();
        } else {
            DB::table('insix_days')->where('server_id', $id)->delete();
            DB::table('insix_marks')->where('server_id', $id)->delete();
            if (Schema::hasTable('insix_asked')) {
                Kept::forget($id);
                DB::table('insix_asked')->where('server_id', $id)->delete();
            }
        }
    }
}
