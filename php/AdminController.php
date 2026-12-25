<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Node;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** For administrators: the routes of the panel's administration let nobody else in. */
final class AdminController
{
    private const float MIB = 1_048_576;

    /** What the lists of servers can be ordered by. */
    private const array BY = ['cpu' => 'AVG(insix_days.cpu)', 'memory' => 'AVG(insix_days.memory)', 'disk' => 'MAX(insix_days.disk)', 'network' => 'SUM(COALESCE(insix_days.rx, 0) + COALESCE(insix_days.tx, 0))', 'players' => 'MAX(insix_days.players_most)', 'crashes' => 'SUM(insix_days.crashes)'];

    public function index(): JsonResponse
    {
        $now = time();

        return new JsonResponse(['nodes' => self::nodes($now), 'kept' => Settings::days()]);
    }

    public function node(Request $request, Node $node): JsonResponse
    {
        $range = Range::of($request);
        $step = $range->step();
        $width = Past::width($step, $range->from, $range->to);
        $points = Past::points(Strips::NODE, $node->id, $step, $range->from, $range->to);

        return new JsonResponse(['from' => $range->from, 'to' => $range->to, 'step' => $width, 'rows' => Past::rows(Past::wide($points, $width, Past::offset($range->from, $range->zone, $width)))]);
    }

    public function busiest(Request $request): JsonResponse
    {
        $asked = $request->validate(['days' => ['nullable', 'in:1,7,30,90'], 'by' => ['nullable', 'in:'.implode(',', array_keys(self::BY))]]);
        $by = $asked['by'] ?? 'cpu';

        return new JsonResponse(['servers' => self::busy((int) ($asked['days'] ?? 7))->orderByRaw(self::BY[$by].' DESC')->limit(20)->get()->map(self::plain(...))->all()]);
    }

    public function sizes(): JsonResponse
    {
        $all = self::advised();

        return new JsonResponse(['servers' => array_slice($all, 0, 100), 'all' => count($all), 'days' => Sizes::DAYS]);
    }

    public function download(Request $request, string $what): StreamedResponse
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'in:1,7,30,90']])['days'] ?? 7);
        [$head, $rows] = match ($what) {
            'servers' => [['server', 'name', 'node', 'days_known', 'hours_on', 'cpu_average_percent', 'cpu_highest_percent', 'cpu_limit_percent', 'memory_average_mib', 'memory_highest_mib', 'memory_limit_mib', 'disk_mib', 'disk_limit_mib', 'received_mib', 'sent_mib', 'players_highest', 'crashes'], self::serverRows($days)],
            'nodes' => [['node', 'time', 'minutes_known', 'cpu_average_percent', 'cpu_highest_percent', 'memory_average_mib', 'memory_highest_mib', 'disk_mib', 'received_mib', 'sent_mib', 'players_average', 'players_highest'], self::nodeRows($days)],
            default => [['server', 'name', 'node', 'what', 'too', 'now', 'proposed', 'days'], self::sizeRows()],
        };

        return response()->streamDownload(function () use ($head, $rows): void {
            $out = fopen('php://output', 'wb');
            // So that Excel reads the letters of every language.
            fwrite($out, "\u{FEFF}");
            fputcsv($out, $head, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), escape: '');
            }
            fclose($out);
        }, "insights-$what-".Fold::day(time()).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * A name that begins like a formula would be one in Excel. Where the comma of a language is a semicolon, Excel cuts the line at ";" and tabs,
     * so what follows one of those begins a cell of its own.
     */
    public static function cell(mixed $value): string
    {
        if (is_string($value)) {
            $value = (string) preg_replace('/([;\t] *)(?=[=+\-@])/', "$1'", (string) preg_replace('/[\r\n]+/', ' ', $value));
        }

        return match (true) {
            $value === null => '',
            is_float($value) => rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.'),
            is_string($value) && preg_match('/^[=+\-@\t]/', $value) === 1 => "'".$value,
            default => (string) $value,
        };
    }

    /** @return list<array<string, mixed>> */
    private static function nodes(int $now): array
    {
        $promised = DB::table('servers')->groupBy('node_id')->selectRaw('node_id, COUNT(*) as servers, SUM(memory) as memory, SUM(disk) as disk, SUM(cpu) as cpu, SUM(memory = 0) as memory_free, SUM(disk = 0) as disk_free, SUM(cpu = 0) as cpu_free')->get()->keyBy('node_id');
        $seen = DB::table('insix_nodes')->get(['node_id', 'seen', 'threads'])->keyBy('node_id');

        return DB::table('nodes')->orderBy('name')->get(['id', 'name', 'memory', 'memory_overallocate', 'disk', 'disk_overallocate'])->map(function (object $node) use ($promised, $seen, $now): array {
            $has = $promised->get($node->id);
            $last = $seen->get($node->id);
            $points = $last === null ? [] : Past::points(Strips::NODE, $node->id, Strips::MINUTES, (int) $last->seen - 300, (int) $last->seen + 60);
            $current = $points === [] ? null : $points[max(array_keys($points))];
            $may = fn (int $size, int $more): ?float => $more === -1 ? null : $size * (1 + $more / 100) * self::MIB;

            return [
                'id' => $node->id, 'name' => $node->name, 'servers' => (int) ($has->servers ?? 0), 'seen' => $last === null ? null : (int) $last->seen, 'silent' => $last === null || $now - $last->seen > Happened::BLIND,
                'size' => ['cpu' => ($last->threads ?? null) === null ? null : $last->threads * 100, 'memory' => $node->memory * self::MIB, 'disk' => $node->disk * self::MIB],
                // What may be promised: more than there is, if the owner allows that; null is any amount.
                'may' => ['memory' => $may($node->memory, $node->memory_overallocate), 'disk' => $may($node->disk, $node->disk_overallocate)],
                'promised' => ['cpu' => (float) ($has->cpu ?? 0), 'memory' => ($has->memory ?? 0) * self::MIB, 'disk' => ($has->disk ?? 0) * self::MIB],
                'free' => ['cpu' => (int) ($has->cpu_free ?? 0), 'memory' => (int) ($has->memory_free ?? 0), 'disk' => (int) ($has->disk_free ?? 0)],
                'used' => $current === null ? null : ['cpu' => $current['cpu'], 'memory' => $current['memory'], 'disk' => $current['disk'], 'players' => $current['players']],
                'full' => Cache::remember("insights:full:$node->id:$node->disk:$node->memory", 600, fn (): array => [
                    'disk' => Forecast::of(Forecast::days(Strips::NODE, $node->id, $now, 'disk'), $node->disk * self::MIB, $current['disk'] ?? null),
                    'memory' => Forecast::of(Forecast::days(Strips::NODE, $node->id, $now, 'memory_most'), $node->memory * self::MIB, $current['memory'] ?? null),
                ]),
            ];
        })->all();
    }

    private static function busy(int $days): \Illuminate\Database\Query\Builder
    {
        return DB::table('insix_days')->join('servers', 'servers.id', '=', 'insix_days.server_id')->join('nodes', 'nodes.id', '=', 'servers.node_id')
            ->where('insix_days.day', '>', Fold::day(time() - $days * 86_400))
            ->groupBy('servers.id', 'servers.uuidShort', 'servers.name', 'nodes.name', 'servers.cpu', 'servers.memory', 'servers.disk')
            ->selectRaw('servers.uuidShort as id, servers.name, nodes.name as node, servers.cpu as cpu_limit, servers.memory as memory_limit, servers.disk as disk_limit, COUNT(*) as days, SUM(insix_days.`on`) as ran,
                AVG(insix_days.cpu) as cpu, MAX(insix_days.cpu_most) as cpu_most, AVG(insix_days.memory) as memory, MAX(insix_days.memory_most) as memory_most, MAX(insix_days.disk) as disk,
                SUM(insix_days.rx) as rx, SUM(insix_days.tx) as tx, MAX(insix_days.players_most) as players_most, SUM(insix_days.crashes) as crashes');
    }

    /** @return array<string, mixed> */
    private static function plain(object $row): array
    {
        $one = ['id' => $row->id, 'name' => $row->name, 'node' => $row->node];
        foreach (['cpu', 'cpu_most', 'memory', 'memory_most', 'disk', 'rx', 'tx', 'players_most', 'crashes', 'cpu_limit', 'memory_limit', 'disk_limit', 'ran'] as $name) {
            $one[$name] = $row->{$name} === null ? null : round((float) $row->{$name}, 1);
        }

        return $one;
    }

    /** Those with the most to win first: too small before too large. @return list<array<string, mixed>> */
    private static function advised(): array
    {
        $servers = DB::table('servers')->join('nodes', 'nodes.id', '=', 'servers.node_id')->whereNull('servers.status')->get(['servers.id', 'servers.uuidShort', 'servers.name', 'nodes.name as node', 'servers.cpu', 'servers.memory', 'servers.disk'])->keyBy('id');
        $all = [];
        foreach (Sizes::query(time())->get() as $use) {
            $server = $servers->get($use->server_id);
            $advice = $server === null ? [] : Sizes::advice($use, $server);
            if ($advice !== []) {
                $all[] = ['id' => $server->uuidShort, 'name' => $server->name, 'node' => $server->node, 'advice' => $advice];
            }
        }
        $small = fn (array $one): int => count(array_filter($one['advice'], fn (array $a): bool => $a['way'] === 'small'));
        $wins = fn (array $one): float => max(array_map(fn (array $a): float => $a['now'] / max(1, $a['then']), $one['advice']));
        usort($all, fn (array $a, array $b): int => [$small($b) > 0, $wins($b), $a['name']] <=> [$small($a) > 0, $wins($a), $b['name']]);

        return $all;
    }

    /** @return iterable<list<mixed>> */
    private static function serverRows(int $days): iterable
    {
        foreach (self::busy($days)->orderBy('servers.name')->cursor() as $row) {
            $mib = fn (mixed $bytes): ?float => $bytes === null ? null : $bytes / self::MIB;
            yield [$row->id, $row->name, $row->node, (int) $row->days, $row->ran / 60, self::real($row->cpu), self::real($row->cpu_most), (int) $row->cpu_limit, $mib($row->memory), $mib($row->memory_most), (int) $row->memory_limit, $mib($row->disk), (int) $row->disk_limit, $mib($row->rx), $mib($row->tx), $row->players_most, (int) $row->crashes];
        }
    }

    /** One row an hour, in UTC. @return iterable<list<mixed>> */
    private static function nodeRows(int $days): iterable
    {
        $now = time();
        $mib = fn (?float $bytes): ?float => $bytes === null ? null : $bytes / self::MIB;
        foreach (DB::table('nodes')->orderBy('name')->get(['id', 'name']) as $node) {
            foreach (Past::points(Strips::NODE, $node->id, Strips::HOURS, $now - $days * 86_400, $now) as $time => $p) {
                yield [$node->name, gmdate('Y-m-d\TH:i\Z', $time), $p['n'], $p['cpu'], $p['cpu_most'], $mib($p['memory']), $mib($p['memory_most']), $mib($p['disk']), $mib($p['rx']), $mib($p['tx']), $p['players'], $p['players_most']];
            }
        }
    }

    /** @return iterable<list<mixed>> */
    private static function sizeRows(): iterable
    {
        foreach (self::advised() as $one) {
            foreach ($one['advice'] as $a) {
                yield [$one['id'], $one['name'], $one['node'], $a['what'].($a['what'] === 'cpu' ? '_percent' : '_mib'), $a['way'], $a['now'], $a['then'], $a['days']];
            }
        }
    }

    private static function real(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
