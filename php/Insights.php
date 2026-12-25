<?php

declare(strict_types=1);

namespace Insights;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/**
 * For other extensions: what a server uses and used. Described in docs/for-extensions.md. Nothing here asks a node, and nothing here looks at rights:
 * whoever shows it to a person checks first that the person may see the server.
 */
final class Insights
{
    /** Goes up when something here is taken away or changes its meaning. */
    public const int API = 1;

    /**
     * What the last look found, at most three minutes ago. Null when the node is silent or does not know the server.
     *
     * @return array{at: int, state: string, cpu: float|null, memory: float|null, disk: float|null, rx: float|null, tx: float|null, players: int|null}|null
     */
    public static function now(Server $server): ?array
    {
        $node = DB::table('insix_nodes')->where('node_id', $server->node_id)->first(['seen', 'last']);
        $last = $node === null || time() - $node->seen > Happened::BLIND ? null : (json_decode($node->last, true)[$server->uuid] ?? null);
        $points = $last === null ? [] : Strips::read(Strips::SERVER, $server->id, Strips::MINUTES, $node->seen - 60, $node->seen + 1);
        if ($points === []) {
            return null;
        }
        $point = $points[max(array_keys($points))];
        $a_second = fn (?float $bytes): ?float => $bytes === null ? null : $bytes / 60;

        return ['at' => (int) $node->seen, 'state' => $last['s'], 'cpu' => $point['cpu'], 'memory' => $point['memory'], 'disk' => $point['disk'], 'rx' => $a_second($point['rx']), 'tx' => $a_second($point['tx']), 'players' => $point['players_most']];
    }

    /**
     * What was, in steps of a minute, a quarter of an hour or an hour, whatever is still kept that far back. Times nobody knows anything about are missing.
     *
     * @return list<array{at: int, seconds: int, minutes: int, on: int, cpu: float|null, cpu_most: float|null, memory: float|null, memory_most: float|null, disk: float|null, rx: float|null, tx: float|null, players: float|null, players_most: int|null}>
     */
    public static function past(Server $server, CarbonInterface $from, CarbonInterface $to): array
    {
        [$from, $to] = [$from->getTimestamp(), min($to->getTimestamp(), time())];
        if ($from < 0 || $to <= $from) {
            return [];
        }
        $step = Past::step($from, $to, time());
        $points = Past::points(Strips::SERVER, $server->id, $step, $from, $to);
        ksort($points);

        return array_map(fn (int $time, array $one): array => ['at' => $time, 'seconds' => Strips::STEP[$step], 'minutes' => $one['n']] + array_diff_key($one, ['n' => 0]), array_keys($points), $points);
    }

    /**
     * One row for each of the last days, oldest first, today included.
     *
     * @return list<array{day: string, minutes: int, on: int, cpu: float|null, cpu_high: float|null, cpu_most: float|null, memory: float|null, memory_high: float|null, memory_most: float|null, disk: float|null, rx: float|null, tx: float|null, players: float|null, players_most: int|null, cpu_full: int, memory_full: int, crashes: int}>
     */
    public static function days(Server $server, int $days = 14): array
    {
        return DB::table('insix_days')->where('server_id', $server->id)->where('day', '>', Fold::day(time() - max(1, min(366, $days)) * 86_400))->orderBy('day')->get()
            ->map(function (object $row): array {
                $one = ['day' => substr((string) $row->day, 0, 10), 'minutes' => $row->known] + (array) $row;
                unset($one['server_id'], $one['known']);

                return $one;
            })->all();
    }

    /**
     * Whether the server is far too large or too small, and what would fit. Empty: it fits, or too little is known.
     *
     * @return list<array{what: 'cpu'|'memory'|'disk', way: 'large'|'small', now: int, then: int, used: float, days: int}>
     */
    public static function advice(Server $server): array
    {
        $use = Sizes::query(time())->where('server_id', $server->id)->first();

        return $use === null ? [] : Sizes::advice($use, $server);
    }

    /**
     * Starts, ends, crashes, versions and backups, oldest first.
     *
     * @return list<array{at: int, kind: string, text: string|null}>
     */
    public static function marks(Server $server, CarbonInterface $from, CarbonInterface $to): array
    {
        return Marks::of($server->id, max(0, $from->getTimestamp()), max(0, $to->getTimestamp()));
    }
}
