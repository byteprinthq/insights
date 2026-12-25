<?php

// 500 servers on five nodes over 60 days, in the database of up.sh: what it takes in rows, disk and time. up.sh <panel>, then this once, then down.sh.
declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Insights\AdminController;
use Insights\Collect;
use Insights\Fold;
use Insights\Insights;
use Insights\Point;
use Insights\ServerController;
use Insights\State;
use Insights\Strips;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;

require __DIR__.'/world.php';
$many = (int) ($argv[1] ?? 500);
$days = 60;
$say = fn (string $what, string $value) => print(str_pad($what, 62).$value."\n");
$ms = function (callable $do): float {
    gc_collect_cycles();
    $start = microtime(true);
    $do();

    return (microtime(true) - $start) * 1000;
};

$owner = person('owner', true);
$nodes = array_map(fn (): FakeNode => FakeNode::make(), range(1, 5));
$servers = [];
for ($i = 0; $i < $many; $i++) {
    $servers[] = server($nodes[$i % 5]->node, $owner, ['name' => "Server $i"]) + ['on' => $nodes[$i % 5]];
}

// Quarters for 60 days, hours and days from them; minutes for the last day. The memory of server 0 is far too large, server 1 is always full, the disks of node 1 fill up.
$now = intdiv(time(), 3600) * 3600;
$from = CarbonImmutable::createFromTimestamp($now, config('app.timezone'))->subDays($days)->startOfDay()->getTimestamp();
$from = intdiv($from, 604_800) * 604_800;
$gib = 2 ** 30;
$point = function (int $i, int $time, int $minutes) use ($from, $gib): array {
    $wave = 0.5 + 0.5 * sin($time / 86_400 * 2 * M_PI + $i);
    $memory = match ($i) { 0 => 0.2, 1 => 1.99, default => 0.7 + $wave * 0.6 } * $gib;

    return ['n' => $minutes, 'on' => $minutes, 'cpu' => 5 + $wave * 60 + $i % 7, 'cpu_most' => 10 + $wave * 90, 'memory' => $memory, 'memory_most' => $memory, 'disk' => 2 * $gib + ($time - $from) / 86_400 * ($i % 5 === 0 ? 5e7 : 0), 'rx' => 1000.0 * $minutes, 'tx' => 5000.0 * $minutes, 'players' => $wave * 10, 'players_most' => (int) ($wave * 12)];
};
$merge = function (array $all, int $kind, int $about, int $step, int $start): array {
    return ['kind' => $kind, 'about' => $about, 'step' => $step, 'start' => $start, 'data' => $all];
};
$write = function (array &$rows): void {
    foreach (array_chunk($rows, 100) as $some) {
        DB::table('insix_strips')->insert($some);
    }
    $rows = [];
};
$rows = [];
foreach ([...array_map(fn (array $s, int $i): array => [Strips::SERVER, $s['id'], $i], $servers, array_keys($servers)), ...array_map(fn (FakeNode $n, int $i): array => [Strips::NODE, $n->node->id, $i], $nodes, array_keys($nodes))] as [$kind, $about, $i]) {
    foreach ([[Strips::QUARTERS, max($from, $now - $days * 86_400), 15], [Strips::HOURS, $from, 60], [Strips::MINUTES, $now - 86_400, 1]] as [$step, $begin, $minutes]) {
        $size = Strips::STEP[$step];
        for ($start = intdiv($begin, Strips::LONG[$step]) * Strips::LONG[$step]; $start < $now; $start += Strips::LONG[$step]) {
            $data = '';
            for ($time = $start; $time < min($now, $start + Strips::LONG[$step]); $time += $size) {
                $one = $point($i, $time, $minutes);
                if ($kind === Strips::NODE) {
                    foreach (['cpu', 'cpu_most', 'memory', 'memory_most', 'disk', 'rx', 'tx', 'players'] as $name) {
                        $one[$name] *= 100;
                    }
                    $one['players_most'] *= 100;
                }
                $data .= Point::pack($one);
            }
            $rows[] = $merge([], $kind, $about, $step, $start);
            $rows[count($rows) - 1]['data'] = $data;
        }
    }
    count($rows) >= 400 && $write($rows);
}
$write($rows);
foreach ($servers as $i => $server) {
    for ($day = 0; $day < $days; $day++) {
        DB::table('insix_marks')->insert(array_map(fn (string $kind, int $n): array => ['server_id' => $server['id'], 'at' => $now - $day * 86_400 - $n * 600 - 60, 'kind' => $kind, 'text' => null], ['backup', 'stop', 'start'], [0, 1, 2]));
    }
}
$date = new ReflectionMethod(Fold::class, 'date');
$times = [];
for ($day = $days; $day >= 0; $day--) {
    $times[] = $ms(fn () => $date->invoke(null, Fold::day($now - 60 - $day * 86_400)));
}
$say("$many servers, one day of all of them counted anew", sprintf('%.0f ms', array_sum($times) / count($times)));
State::set('last', $now - 60);
State::set('since', $now - $days * 86_400);
State::set('quarters', $now);
State::set('hours', $now);

// The first tidy takes away the quarters that are too old, 500 rows a look.
$before = DB::table('insix_strips')->count();
$took = [];
for ($i = 0; $i < 60 && DB::table('insix_strips')->where('step', Strips::QUARTERS)->where('start', '<', $now - 16 * 86_400)->exists(); $i++) {
    $took[] = $ms(fn () => Strips::tidy(Strips::QUARTERS, $now - 14 * 86_400));
}
$say('too old rows deleted, 500 at a time', sprintf('%d rows, at most %.0f ms a time', $before - DB::table('insix_strips')->count(), max($took ?: [0])));

// The look of a minute, through real requests to the pretended nodes, over two hours: minutes, quarters and hours.
$up = 100_000;
$look = function (int $time) use ($nodes, $servers, &$up): float {
    $up += 60;
    foreach ($nodes as $n => $node) {
        $said = [];
        foreach ($servers as $i => $server) {
            $i % 5 === $n && $said[$server['uuid']] = ['up' => $up, 'cpu' => 20 + $i % 50, 'memory' => match ($i) { 0 => 2e8, 1 => 2 ** 31, default => 2 ** 30 }, 'disk' => 3 * 2 ** 30, 'rx' => $up * 100, 'tx' => $up * 900];
        }
        $node->say($said);
    }
    $start = microtime(true);
    Collect::look($time);

    return (microtime(true) - $start) * 1000;
};
$looks = ['minute' => [], 'quarter' => [], 'hour' => []];
DB::connection()->enableQueryLog();
$queries = [];
for ($time = $now + 5; $time < $now + 7500; $time += 60) {
    DB::flushQueryLog();
    $took = $look($time);
    $minute = intdiv($time, 60) * 60;
    $looks[$minute % 3600 === 0 ? 'hour' : ($minute % 900 === 0 ? 'quarter' : 'minute')][] = $took;
    $queries[] = count(DB::getQueryLog());
}
DB::connection()->disableQueryLog();
foreach ($looks as $name => $all) {
    sort($all);
    $say("a look, $name (".count($all).' of them)', sprintf('middle %.0f ms, longest %.0f ms', $all[intdiv(count($all), 2)], end($all)));
}
sort($queries);
$say('questions to the database in a look', $queries[intdiv(count($queries), 2)].' in the middle, at most '.end($queries));
$say('requests to the nodes in '.count($queries).' looks', array_sum(array_map(fn (FakeNode $n): int => count($n->asked()), $nodes)).' to 5 nodes');
$say('memory of PHP at most', round(memory_get_peak_usage(true) / 2 ** 20).' MiB (with the test itself)');

// Rows and disk
foreach (['strips', 'days', 'marks', 'nodes', 'state'] as $table) {
    DB::statement("ANALYZE TABLE insix_$table");
    $size = DB::selectOne('SELECT data_length + index_length AS size, data_free AS free FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', ["insix_$table"]);
    $say("insix_$table", sprintf('%d rows, %.1f MiB', DB::table("insix_$table")->count(), $size->size / 2 ** 20));
}
$each = DB::table('insix_strips')->groupBy('step')->selectRaw('step, COUNT(*) as many, SUM(LENGTH(data)) as size')->get();
foreach ($each as $one) {
    $say('  step '.[1 => 'minutes', 2 => 'quarters', 3 => 'hours'][$one->step], sprintf('%d rows, %.1f MiB of values', $one->many, $one->size / 2 ** 20));
}

// The limits are wall time and hold on a machine that is not busy. Compared on 2026-12-25 at a load above 30, with the same data and runs taking turns:
// the month of a server took 37 ms of processor time (middle of 20) with the code before and after the second test; the wall time swung more between two
// copies of the same code than between old and new. A limit passed on a busy machine is compared that way first.
// The pages: the controllers are called as the routes call them.
$app->forgetScopedInstances();
Carbon\Carbon::setTestNow(CarbonImmutable::createFromTimestamp($now + 7440));
$page = function (string $what, callable $do, float $most) use ($ms, $say, $owner): mixed {
    $all = [];
    $got = null;
    for ($i = 0; $i < 7; $i++) {
        $all[] = $ms(function () use ($do, $owner, &$got): void {
            $got = $do(function (array $with) use ($owner): Request {
                $request = Request::create('/', 'GET', $with);
                $request->setUserResolver(fn () => $owner);

                return $request;
            });
            $got = $got instanceof Symfony\Component\HttpFoundation\StreamedResponse ? (function () use ($got): string {
                ob_start();
                $got->sendContent();

                return (string) ob_get_clean();
            })() : $got->getContent();
        });
    }
    sort($all);
    $say($what, sprintf('middle %.0f ms, longest %.0f ms, %.0f KiB', $all[3], $all[6], strlen($got) / 1024));
    is("$what in time", true, $all[3] < $most);

    return json_decode($got, true) ?? $got;
};
$model = Server::query()->findOrFail($servers[5]['id']);
foreach (['hour', 'day', 'week', 'month'] as $range) {
    $got = $page("server, $range", fn (callable $ask) => app(ServerController::class)->show($ask(['range' => $range, 'zone' => 'Europe/Berlin']), $model), 400);
    is("$range has points, at most 400", true, count($got['rows']) > 10 && count($got['rows']) <= 400);
    is("$range has the time before", true, count($got['before']['rows'] ?? []) >= ($range === 'hour' ? 4 : 10));
}
$page('server, own range of 58 days', fn (callable $ask) => app(ServerController::class)->show($ask(['range' => 'own', 'from' => $now - 58 * 86_400, 'to' => $now]), $model), 500);
$page('the small box', fn (callable $ask) => app(ServerController::class)->box($ask([]), $model), 250);
$admin = app(AdminController::class);
$got = $page('all nodes', fn () => $admin->index(), 1000);
is('five nodes', 5, count($got['nodes']));
$first = array_values(array_filter($got['nodes'], fn (array $n): bool => $n['id'] === $nodes[0]->node->id))[0];
echo 'node with disks that fill up: ', json_encode($first['full']['disk']), "\n";
$got = $page('a node, month', fn (callable $ask) => $admin->node($ask(['range' => 'month']), Node::query()->findOrFail($nodes[0]->node->id)), 400);
foreach (['cpu', 'memory', 'disk', 'network', 'players', 'crashes'] as $by) {
    $got = $page("busiest by $by, 30 days", fn (callable $ask) => $admin->busiest($ask(['by' => $by, 'days' => 30])), 600);
    is("twenty by $by", min(20, $many), count($got['servers']));
}
$got = $page('sizes', fn () => $admin->sizes(), 1500);
$of = fn (string $name): array => array_values(array_filter($got['servers'], fn (array $s): bool => $s['name'] === $name))[0]['advice'] ?? [];
is('server 0 has far too much memory', ['memory', 'large'], [($m = array_values(array_filter($of('Server 0'), fn (array $a): bool => $a['what'] === 'memory')))[0]['what'] ?? null, $m[0]['way'] ?? null]);
is('server 1 has too little', ['memory', 'small'], [($m = array_values(array_filter($of('Server 1'), fn (array $a): bool => $a['what'] === 'memory')))[0]['what'] ?? null, $m[0]['way'] ?? null]);
foreach (['servers', 'nodes', 'sizes'] as $what) {
    $got = $page("file of $what, 30 days", fn (callable $ask) => $admin->download($ask(['days' => 30]), $what), 3000);
    is("file of $what has lines", true, substr_count($got, "\n") > 5);
}
$took = $ms(fn () => Insights::now($model) !== null && Insights::past($model, now()->subDays(7), now()) && Insights::days($model) && Insights::advice($model));
$say('public class: now, past week, days, advice', sprintf('%.0f ms', $took));
done();
