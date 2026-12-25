<?php

declare(strict_types=1);

namespace Insights;

/**
 * What happened to a server between two looks. Only compares; whether an end was wanted is found out by Ended.
 *
 * What is remembered of a server: s (state), b (when it began), rx and tx (what the node had counted), out (it ended at this look and nobody knows why
 * yet), at (when, if it is known better than that), from (the look before that), said (the node said that it was being stopped), p, pa, pw, ph and pk (php/Players.php).
 */
final class Happened
{
    /** Seconds between two looks from which on nobody knows what happened in between. Then nothing is guessed. */
    public const int BLIND = 200;

    /** The times of two looks at the same start may differ by this. */
    private const int WOBBLE = 20;

    /**
     * @param array<string, mixed>|null $old
     * @param array<string, mixed> $now a Reading
     * @param int|null $before when the node was last asked, null when that is too long ago
     * @return array{array<string, mixed>, list<array{string, int}>, bool} what to remember, the marks (kind, time), and whether it began anew
     */
    public static function of(?array $old, array $now, int $time, ?int $before): array
    {
        $on = $now['state'] !== 'offline';
        $seen = ['s' => $now['state'], 'b' => $on ? ($now['started'] ?? $old['b'] ?? null) : null, 'rx' => $now['rx'], 'tx' => $now['tx']];
        if ($old === null || $before === null) {
            return [$seen, [], false];
        }
        $was = $old['s'] !== 'offline';
        $anew = $was && $on && ($old['b'] ?? null) !== null && $now['started'] !== null && $now['started'] > $old['b'] + self::WOBBLE;
        $out = $anew || $was && ! $on || $old['s'] === 'stopping' && in_array($now['state'], ['starting', 'running'], true);
        $marks = [];
        if (isset($old['out'])) {
            // It ended again before the last end was clear: nobody stops a server twice in a minute.
            if ($out) {
                $marks[] = ['crash', $old['at'] ?? $old['out']];
            } else {
                $seen += array_intersect_key($old, ['out' => 1, 'at' => 1, 'from' => 1, 'said' => 1]);
            }
        }
        if ($out) {
            $seen += ['out' => $time, 'from' => $before, 'said' => $old['s'] === 'stopping'];
        }
        $began = $on && (! $was || $out);
        if ($began) {
            $marks[] = ['start', $start = max($before, min($time, $now['started'] ?? $time))];
            if ($out) {
                // It is back already, so it ended before that and not at this look.
                $seen['at'] = max($before, $start - 1);
            }
        }

        return [$seen, $marks, $began];
    }
}
