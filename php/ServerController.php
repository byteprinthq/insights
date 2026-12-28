<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;

final class ServerController
{
    /** Everything the page of a server shows, in one answer. */
    public function show(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('ext.insights.view', $server), 403);
        $range = Range::of($request);
        $step = $range->step();
        $points = Past::points(Strips::SERVER, $server->id, $step, $range->from, $range->to);
        $width = Past::width($step, $range->from, $range->to);
        $marks = Marks::of($server->id, $range->from, $range->to);
        $before = $range->before();
        $old = $then = null;
        if ($before !== null) {
            $was = Past::points(Strips::SERVER, $server->id, $before->step(), $before->from, $before->to);
            $then = Past::whole($was);
            // The minutes of last week are gone, its quarters are not.
            $wide = max($width, Strips::STEP[$before->step()]);
            $old = ['step' => $wide, 'rows' => Past::rows(Past::wide($was, $wide, Past::offset($before->from, $range->zone, $wide)), $range->from - $before->from)];
        }
        $limits = self::limits($server);

        return new JsonResponse([
            'from' => $range->from, 'to' => $range->to, 'step' => $width, 'limits' => $limits, 'weeks' => $range->weeks(),
            'rows' => Past::rows(Past::wide($points, $width, Past::offset($range->from, $range->zone, $width))),
            'before' => $old, 'marks' => $marks,
            'whole' => self::said(Past::whole($points)), 'then' => self::said($then),
            'unusual' => Unusual::of($points, Strips::STEP[$step], $limits, $marks, $then, $range->from, $range->to, $range->zone),
            'disk' => self::disk($server, $range->now), 'own' => self::own($server, $range, $width, $request->user()->language), 'ticks' => Measure::shown($request->user(), $server),
        ] + self::looked($server, $range->now));
    }

    /** What other extensions handed in, or the game said, as charts of the same time. @return list<array{name: string, label: string|null, step: int, rows: list<array{int, int, int, float, float, float}>}> */
    private static function own(Server $server, Range $range, int $width, ?string $language): array
    {
        $names = Kept::names($server->id, $range->from);
        [$step, $read] = Kept::read(array_map(fn (object $one): int => $one->id, array_values($names)), $range->from, $range->to, max(300, $width), $range->now);
        $found = [];
        foreach ($names as $name => $one) {
            $points = $read[$one->id];
            $label = in_array($name, Kept::KNOWN, true) ? null : Kept::label($name, $language);
            if ($points === [] || $label === null && ! in_array($name, Kept::KNOWN, true)) {
                continue;
            }
            ksort($points);
            $found[] = ['name' => $name, 'label' => $label, 'step' => $step, 'rows' => array_map(fn (int $time, array $point): array => [$time, 1, 1, round($point[1], 2), round($point[2], 2), round($point[3], 2)], array_keys($points), $points)];
        }

        return $found;
    }

    /** The same as the event "insights.figures", for the browser. */
    public function figures(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('ext.insights.view', $server), 403);
        $range = $request->validate(['range' => ['nullable', 'string', 'in:'.implode(',', array_keys(Figures::RANGES))]])['range'] ?? 'day';

        return new JsonResponse(Figures::for($request->user(), $server, $range) ?? abort(403));
    }

    public function heat(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('ext.insights.view', $server), 403);
        $data = $request->validate(['what' => ['required', 'string', 'in:'.implode(',', array_keys(Heat::KINDS))], 'zone' => ['nullable', 'string', 'max:64', 'timezone:all_with_bc']]);

        return new JsonResponse(Heat::of($server->id, $data['what'], $data['zone'] ?? config('app.timezone'), time()));
    }

    /** Whether the game is asked for its ticks. It writes into the console, so it takes the right to do that by hand. */
    public function ticks(Request $request, Server $server): JsonResponse
    {
        abort_unless(Measure::may($request->user(), $server), 403);
        abort_unless(Measure::fits($server), 422);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        Measure::set($request->user(), $server, $on);
        Activity::event('server:insights.ticks_'.($on ? 'on' : 'off'))->subject($server)->log();

        return new JsonResponse(Measure::shown($request->user(), $server));
    }

    /** The small box on the first page of a server: the last day, nothing else. */
    public function box(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('ext.insights.view', $server), 403);
        abort_unless(Settings::box(), 404);
        $now = time();
        $to = intdiv($now, 60) * 60;
        $from = $to - 86_400;
        $points = Past::points(Strips::SERVER, $server->id, Strips::QUARTERS, $from, $to);
        $limits = self::limits($server);
        $zone = $request->validate(['zone' => ['nullable', 'string', 'max:64', 'timezone:all_with_bc']])['zone'] ?? config('app.timezone');

        return new JsonResponse(['from' => $from, 'to' => $to, 'step' => 900, 'limits' => $limits, 'rows' => Past::rows($points), 'whole' => self::said(Past::whole($points)),
            'unusual' => array_slice(Unusual::of($points, 900, $limits, Marks::of($server->id, $from, $to), null, $from, $to, $zone), 0, 1)]);
    }

    /** @return array{cpu: float, memory: float, disk: float} percent and bytes, 0 is no limit */
    public static function limits(Server $server): array
    {
        return ['cpu' => (float) $server->cpu, 'memory' => $server->memory * 1_048_576.0, 'disk' => $server->disk * 1_048_576.0];
    }

    /** @param array<string, mixed>|null $whole @return array<string, mixed>|null */
    private static function said(?array $whole): ?array
    {
        return $whole === null ? null : array_map(fn (mixed $value): mixed => is_float($value) ? round($value, 1) : $value, $whole);
    }

    /** @return array<string, mixed>|null when the disk is full, if that is less than three months away and more than a guess */
    private static function disk(Server $server, int $now): ?array
    {
        $when = $server->disk > 0 ? Forecast::of(Forecast::days(Strips::SERVER, $server->id, $now, 'disk'), $server->disk * 1_048_576.0) : null;

        return $when !== null && $when['state'] === 'soon' && $when['sure'] !== 'poor' && $when['days'] <= 90 ? $when : null;
    }

    /** @return array{looked: int|null, silent: bool} when the node last answered, and whether it should have by now */
    private static function looked(Server $server, int $now): array
    {
        $seen = DB::table('insix_nodes')->where('node_id', $server->node_id)->value('seen');

        return ['looked' => $seen === null ? null : (int) $seen, 'silent' => $seen === null || $now - $seen > Happened::BLIND];
    }
}
