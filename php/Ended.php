<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;

/** Servers that ended: did somebody want that, did the game say goodbye, or did it crash? */
final class Ended
{
    /** Seconds until the word of a stop button in the browser has come from the node, which sends it once a minute. */
    public const int NEWS = 80;

    /** More than this many at once on one node is no crash of a game: the node itself was away for a moment. */
    public const int MANY = 10;

    /**
     * @param array<string, array<string, mixed>> $last what is remembered of each server of the node, by uuid; what is clear is taken out of it
     * @param array<string, object> $servers by uuid
     * @return list<array{int, string, int}> marks: server, kind, time
     */
    public static function clear(array &$last, array $servers, Node $node, int $time): array
    {
        $open = array_filter($last, fn (array $seen): bool => isset($seen['out']));
        if ($open === []) {
            return [];
        }
        $marks = [];
        $wanted = self::wanted(array_intersect_key($servers, $open), min(array_column($open, 'from')) - 90, $time);
        $ask = [];
        foreach ($open as $uuid => $seen) {
            if ($seen['said'] || isset($wanted[$servers[$uuid]->id])) {
                $marks[] = [$servers[$uuid]->id, 'stop', $seen['at'] ?? $seen['out']];
                unset($last[$uuid]['out'], $last[$uuid]['at'], $last[$uuid]['from'], $last[$uuid]['said'], $open[$uuid]);
            } elseif ($seen['out'] === $time && $seen['s'] === 'offline') {
                $ask[$servers[$uuid]->id] = [$node, $uuid];
            }
        }
        // One question for each server, but only when it ended and nobody knows why, and never for many.
        $lines = $ask === [] || count($ask) > self::MANY ? [] : Ask::lines($ask);
        $together = array_count_values(array_column($open, 'out'));
        foreach ($open as $uuid => $seen) {
            $kind = match (true) {
                isset($lines[$servers[$uuid]->id]) && self::goodbye($lines[$servers[$uuid]->id]) => 'stop',
                $time - $seen['out'] < self::NEWS => null,
                $together[$seen['out']] > self::MANY => 'node',
                default => 'crash',
            };
            if ($kind !== null) {
                $marks[] = [$servers[$uuid]->id, $kind, $seen['at'] ?? $seen['out']];
                unset($last[$uuid]['out'], $last[$uuid]['at'], $last[$uuid]['from'], $last[$uuid]['said']);
            }
        }

        return $marks;
    }

    /** Games say so when they are closed in order. @param list<string> $lines */
    public static function goodbye(array $lines): bool
    {
        return preg_match('/\b(stopping (the )?server|server (is )?(shutting down|stopping|closed)|shutting down( the)? (server|proxy)|closing (the )?(server|listener))\b/i', implode("\n", array_slice($lines, -40))) === 1;
    }

    /** Which of them somebody or a schedule stopped, by id. @param array<string, object> $servers @return array<int, true> */
    private static function wanted(array $servers, int $from, int $to): array
    {
        $stops = [];
        foreach ($servers as $server) {
            $stops[$server->id] = ltrim(trim((string) $server->config_stop), '/');
        }
        $said = fn (int $id, mixed $command): bool => is_string($command) && $stops[$id] !== '' && ltrim(trim($command), '/') === $stops[$id];
        $between = array_map(fn (int $time): string => now()->setTimestamp($time)->toDateTimeString(), [$from, $to + 5]);
        $wanted = [];
        $written = DB::table('activity_logs')->join('activity_log_subjects', 'activity_log_subjects.activity_log_id', '=', 'activity_logs.id')->whereBetween('activity_logs.timestamp', $between)
            ->whereIn('activity_logs.event', ['server:power.stop', 'server:power.restart', 'server:power.kill', 'server:console.command'])
            ->where('activity_log_subjects.subject_type', (new Server)->getMorphClass())->whereIn('activity_log_subjects.subject_id', array_keys($stops))
            ->get(['activity_logs.event', 'activity_logs.properties', 'activity_log_subjects.subject_id as id']);
        foreach ($written as $one) {
            if ($one->event !== 'server:console.command' || $said($one->id, json_decode((string) $one->properties, true)['command'] ?? null)) {
                $wanted[$one->id] = true;
            }
        }
        // The panel's schedules leave no word in its records.
        $tasks = DB::table('schedules')->join('tasks', 'tasks.schedule_id', '=', 'schedules.id')->whereIn('schedules.server_id', array_keys($stops))
            ->where(fn ($query) => $query->where('schedules.is_processing', true)->orWhere('schedules.last_run_at', '>=', $between[0]))->whereIn('tasks.action', ['power', 'command'])
            ->get(['schedules.server_id as id', 'tasks.action', 'tasks.payload']);
        foreach ($tasks as $task) {
            if ($task->action === 'power' ? $task->payload !== 'start' : $said($task->id, $task->payload)) {
                $wanted[$task->id] = true;
            }
        }

        return $wanted;
    }
}
