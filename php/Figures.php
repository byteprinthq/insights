<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The two questions other extensions ask, as events of the panel: where Insights is missing, switched off or older nobody answers, and nothing breaks.
 * Described in docs/for-extensions.md. Their names, what they take and what they answer stay as they are; new keys may come, a change gets a new name.
 */
final class Figures
{
    /** Seconds of the time and of one point. */
    public const array RANGES = ['day' => [86_400, 900], 'week' => [604_800, 7200], 'month' => [2_592_000, 21_600]];

    /** Seconds one answer is good for everybody who may see it. */
    private const int GOOD = 50;

    private const array UNITS = ['processor' => 'percent', 'memory' => 'bytes', 'disk' => 'bytes', 'network' => 'rate', 'people' => 'count'];

    public static function listen(): void
    {
        // A mistake in here is written into the log and never becomes one of the extension that asked.
        Event::listen('insights.figures', static fn (mixed $user = null, mixed $server = null, mixed $range = 'day'): ?array => rescue(
            fn (): ?array => $user instanceof User && $server instanceof Server && is_string($range) ? self::for($user, $server, $range) : null,
        ));
        Event::listen('insights.keep', static fn (mixed $server = null, mixed $figures = null): ?int => rescue(
            fn (): ?int => $server instanceof Server && $server->exists && is_array($figures) ? Kept::keep($server->id, $figures, time()) : null,
        ));
    }

    /** Null for whoever may not see the insights of this server. @return array<string, mixed>|null */
    public static function for(User $user, Server $server, string $range): ?array
    {
        if (! isset(self::RANGES[$range]) || ! $user->can('ext.insights.view', $server) || ! Allowed::open($server)) {
            return null;
        }
        $found = Cache::remember("insights:figures:$server->id:$range", self::GOOD, fn (): array => self::of($server, $range, time()));
        // The word is in the language of whoever asks, so it is not kept with the rest.
        $found['figures'] = array_map(fn (array $one): array => isset($one['name']) ? ['label' => Kept::label($one['name'], $user->language)] + array_diff_key($one, ['name' => 0]) : $one, $found['figures']);

        return $found;
    }

    /** @return array<string, mixed> */
    public static function of(Server $server, string $range, int $now): array
    {
        [$long, $step] = self::RANGES[$range];
        $to = intdiv($now, $step) * $step + $step;
        $from = $to - $long;
        $points = Past::wide(Past::points(Strips::SERVER, $server->id, $range === 'month' ? Strips::HOURS : Strips::QUARTERS, $from, $now), $step, 0);
        $last = Insights::now($server);
        $limits = ServerController::limits($server);
        $read = [
            'processor' => fn (array $one): ?float => $one['cpu'], 'memory' => fn (array $one): ?float => $one['memory'], 'disk' => fn (array $one): ?float => $one['disk'],
            'network' => fn (array $one): ?float => $one['rx'] === null && $one['tx'] === null ? null : ($one['rx'] + $one['tx']) / ($one['n'] * 60),
            'people' => fn (array $one): ?float => $one['players'],
        ];
        $highest = ['processor' => 'cpu_most', 'memory' => 'memory_most', 'disk' => 'disk', 'people' => 'players_most'];
        $live = $last === null ? [] : ['processor' => $last['cpu'], 'memory' => $last['memory'], 'disk' => $last['disk'], 'network' => $last['rx'] === null && $last['tx'] === null ? null : $last['rx'] + $last['tx'], 'people' => $last['players']];
        $all = Past::whole($points);
        $figures = [];
        foreach ($read as $name => $value) {
            $line = [];
            for ($time = $from; $time < $to; $time += $step) {
                $line[] = isset($points[$time]) ? self::short($value($points[$time]), $name) : null;
            }
            $known = array_filter($line, fn (?float $one): bool => $one !== null);
            if ($known === [] && ($live[$name] ?? null) === null) {
                continue;
            }
            $most = isset($highest[$name]) ? max([0.0, ...array_map(fn (array $one): float => (float) $one[$highest[$name]], $points)]) : max([0.0, ...$known]);
            $figures[$name] = [
                'unit' => self::UNITS[$name], 'limit' => ($limit = ['processor' => $limits['cpu'], 'memory' => $limits['memory'], 'disk' => $limits['disk']][$name] ?? 0.0) > 0 ? $limit : null,
                'now' => self::short($live[$name] ?? null, $name), 'average' => $all === null ? null : self::short($value($all), $name), 'least' => $known === [] ? null : min($known), 'most' => $known === [] ? null : self::short($most, $name),
                'points' => $line,
            ];
        }
        foreach (self::handed($server, $from, $to, $step, $now) as $name => $one) {
            $figures[$name] = $one;
        }
        $marks = array_values(array_filter(Marks::of($server->id, $from, $now), fn (array $one): bool => in_array($one['kind'], ['start', 'stop', 'restart', 'crash', 'node', 'version', 'game'], true)));

        return ['range' => $range, 'from' => $from, 'to' => $to, 'step' => $step, 'state' => $last['state'] ?? null, 'seen' => $last['at'] ?? null, 'figures' => $figures, 'marks' => array_slice($marks, -50)];
    }

    /** @return array<string, array<string, mixed>> by name */
    private static function handed(Server $server, int $from, int $to, int $step, int $now): array
    {
        $names = Kept::names($server->id, $from);
        [$width, $read] = Kept::read(array_map(fn (object $one): int => $one->id, array_values($names)), $from, $to, $step, $now);
        $found = [];
        foreach ($names as $name => $one) {
            $points = $read[$one->id];
            if ($points === []) {
                continue;
            }
            $all = array_reduce($points, Kept::together(...));
            $line = [];
            for ($time = $from; $time < $to; $time += $step) {
                $at = intdiv($time, $width) * $width;
                $line[] = isset($points[$at]) ? round($points[$at][1], 2) : null;
            }
            $found[$name] = (in_array($name, Kept::KNOWN, true) ? [] : ['name' => $name]) + [
                'unit' => 'count', 'limit' => null, 'now' => $now - $one->seen <= Kept::FRESH ? round($one->value, 2) : null,
                'average' => round($all[1], 2), 'least' => round($all[2], 2), 'most' => round($all[3], 2), 'points' => $line,
            ];
        }

        return $found;
    }

    private static function short(?float $value, string $name): ?float
    {
        return $value === null ? null : round($value, in_array($name, ['processor', 'people'], true) ? 1 : 0);
    }
}
