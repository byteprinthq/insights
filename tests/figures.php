<?php

// Figures of other extensions, the two questions they ask, the ticks and the hours of the week, in the database of up.sh with pretended nodes. Then once
// more with many servers: what it takes. figures.php [servers]
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Insights\Collect;
use Insights\Figures;
use Insights\Heat;
use Insights\Insights;
use Insights\Kept;
use Insights\Measure;
use Insights\Point;
use Insights\State;
use Insights\Strips;
use Insights\Ticks;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;

require __DIR__.'/world.php';
$many = (int) ($argv[1] ?? 100);
// Jobs are tried here by hand, with a clock of the test.
config(['queue.default' => 'nothing', 'queue.connections.nothing' => ['driver' => 'null']]);
// The installed extension may listen already with its own copy of the class; this is the one that is tried here.
foreach (['insights.figures', 'insights.keep'] as $name) {
    Illuminate\Support\Facades\Event::forget($name);
}
is('nobody answers where Insights is missing', [[], []], [event('insights.figures', [null, null, 'day']), event('insights.keep', [null, []])]);
Figures::listen();

$owner = person('owner');
$stranger = person('stranger');
$helper = person('helper');
$one = FakeNode::make();
[$a, $b] = [server($one->node, $owner, ['startup' => 'java -jar server.jar']), server($one->node, $owner)];
[$sa, $sb] = [Server::query()->findOrFail($a['id']), Server::query()->findOrFail($b['id'])];
$subuser = Subuser::query()->forceCreate(['user_id' => $helper->id, 'server_id' => $sa->id, 'permissions' => ['websocket.connect']]);
$figures = fn ($user, $server, $range = 'day'): mixed => event('insights.figures', [$user, $server, $range])[0] ?? null;
$rows = fn (int $server): int => DB::table('insix_figures')->whereIn('name_id', DB::table('insix_names')->where('server_id', $server)->select('id'))->count();

// Handing in
$now = intdiv(time(), 300) * 300 + 10;
is('two good ones', 2, Kept::keep($sa->id, ['frames' => 58.5, 'palworld:bases' => 4], $now));
is('again within the minute', 0, Kept::keep($sa->id, ['frames' => 1], $now + 30));
is('another name within the minute', 1, Kept::keep($sa->id, ['chunks' => 900], $now + 30));
foreach (['Frames', 'x', 'a:b:c', 'palworld:', ':x', "frames\n", 'p; DROP', str_repeat('a', 40).':x', 'palworld:'.str_repeat('a', 40), 5] as $name) {
    is('no name: '.json_encode($name), 0, Kept::keep($sa->id, [$name => 1], $now + 100));
}
foreach ([-1, INF, NAN, 1e13, '5', null, true, [1], new stdClass] as $value) {
    is('no value: '.get_debug_type($value), 0, Kept::keep($sa->id, ['frames' => $value], $now + 100));
}
is('two rows for each name, no more', 6, $rows($sa->id));
Kept::keep($sa->id, ['frames' => 41.5], $now + 120);
$id = Kept::names($sa->id, 0)['frames']->id;
$read = fn (int $from, int $to, int $width): array => array_map(fn (array $p): array => array_map(fn ($v) => round($v, 3), $p), array_values(Kept::read([$id], $from, $to, $width, $now)[1][$id]));
is('average, lowest and highest of the same five minutes', [[2.0, 50.0, 41.5, 58.5]], $read($now - 3600, $now + 3600, 300));
is('and of the hour', [2.0, 50.0, 41.5, 58.5], $read($now - 30 * 86_400, $now + 3600, 21_600)[0]);
is('at most twelve names', 12, (function () use ($sb, $now): int {
    foreach (range(1, 30) as $i) {
        Kept::keep($sb->id, ["shop:n$i" => $i], $now);
    }

    return DB::table('insix_names')->where('server_id', $sb->id)->count();
})());
is('but the five known ones always have room, also behind many others', [2, 14], [Kept::keep($sb->id, array_fill_keys(array_map(fn (int $i): string => "more:n$i", range(1, 40)), 1) + ['people' => 2, 'ticks' => 20], $now), DB::table('insix_names')->where('server_id', $sb->id)->count()]);
DB::table('insix_names')->where('server_id', $sb->id)->whereIn('name', ['people', 'ticks'])->delete();
is('the event keeps, too', [1], event('insights.keep', [$sa, ['ticks' => 19.9]]));
is('nonsense is answered with nothing', [null], event('insights.keep', [$sa, 'x']));
is('and so is a server that does not exist', [null], event('insights.keep', [new Server, ['ticks' => 1]]));

// Asking
$minute = intdiv(time(), 60) * 60;
State::set('quarters', intdiv($minute, 900) * 900 - 86_400);
for ($i = 180; $i >= 0; $i--) {
    Strips::put(Strips::MINUTES, $minute - $i * 60, ['1:'.$sa->id => Point::pack(['n' => 1, 'on' => 1, 'cpu' => 50.0, 'cpu_most' => 90.0, 'memory' => 2.0 ** 30, 'memory_most' => 2.0 ** 30, 'disk' => 2.0 ** 31, 'rx' => 600.0, 'tx' => 60.0, 'players' => 3.0, 'players_most' => 4])]);
}
$got = $figures($owner, $sa);
is('names', ['processor', 'memory', 'disk', 'network', 'people', 'chunks', 'frames', 'palworld:bases', 'ticks'], array_keys($got['figures']));
is('a day in quarters of an hour', [96, 900, 86_400], [count($got['figures']['processor']['points']), $got['step'], $got['to'] - $got['from']]);
is('processor', ['percent', 200.0, 50.0, 90.0], [$got['figures']['processor']['unit'], $got['figures']['processor']['limit'], $got['figures']['processor']['average'], $got['figures']['processor']['most']]);
is('network in a second', 11.0, $got['figures']['network']['average']);
is('people', [3.0, 4.0], [$got['figures']['people']['average'], $got['figures']['people']['most']]);
is('unknown stays unknown', null, $got['figures']['processor']['points'][0]);
is('no word for a name of an extension that is not there', null, $got['figures']['palworld:bases']['label']);
// The client API of the panel does not know the language of the reader, so it has to come from the person who asks.
app('translator')->addLines(['insights.bases' => 'Bases'], 'en', 'ext-palworld');
app('translator')->addLines(['insights.bases' => 'القواعد'], 'ar', 'ext-palworld');
is('the word in the language of whoever asks', ['Bases', 'القواعد'], array_map(function (string $language) use ($owner, $sa): ?string {
    $owner->language = $language;

    return event('insights.figures', [$owner, $sa, 'day'])[0]['figures']['palworld:bases']['label'];
}, ['en', 'ar']));
is('the name itself is not said twice', false, isset($got['figures']['palworld:bases']['name']));
is('week and month', [[84, 604_800], [120, 2_592_000]], array_map(fn (string $r): array => [count(($g = $figures($owner, $sa, $r))['figures']['processor']['points']), $g['to'] - $g['from']], ['week', 'month']));
is('frames in the month', 50.0, $figures($owner, $sa, 'month')['figures']['frames']['average']);
is('no such time', null, $figures($owner, $sa, 'year'));
is('a stranger gets nothing', null, $figures($stranger, $sa));
is('a helper without the right gets nothing', null, $figures($helper, $sa));
$subuser->forceFill(['permissions' => ['websocket.connect', 'ext.insights.view']])->save();
is('with the right, everything', true, is_array($figures($helper->fresh(), $sa->fresh())));
is('nonsense gets nothing', [null, null, null], [$figures(null, $sa), $figures($owner, 5), $figures($owner, $sa, ['day'])]);
$queries = 0;
DB::listen(function () use (&$queries): void {
    $queries++;
});
Cache::forget("insights:figures:$sa->id:day");
$figures($owner->fresh(), $sa);
$first = $queries;
$figures($owner, $sa);
is('the second within a minute asks the database nothing more', true, $queries - $first <= 1);
echo "queries for a day: $first, bytes of the answer: ", strlen((string) json_encode($got)), "\n";

// People that are handed in are in everything Insights shows
$clock = $minute;
$say = fn (array $more = []) => $one->say([$sa->uuid => ['cpu' => 10, 'memory' => 5, 'disk' => 5, 'up' => 5000], $sb->uuid => $more + ['cpu' => 1, 'memory' => 1, 'disk' => 1, 'up' => 5000]]);
DB::table('insix_names')->where('server_id', $sb->id)->delete();
Kept::keep($sb->id, ['people' => 7], $clock + 30);
is('one row of people, no values of its own', 0, $rows($sb->id));
$say();
Collect::look($clock += 60);
$last = function (Server $s) use (&$clock): ?array {
    $points = Strips::read(Strips::SERVER, $s->id, Strips::MINUTES, $clock - 60, $clock + 60);

    return $points === [] ? null : $points[max(array_keys($points))];
};
is('in the values of the server', 7, $last($sb)['players_most']);
is('and of the node', 7, (fn (array $p): int => end($p)['players_most'])(Strips::read(Strips::NODE, $one->node->id, Strips::MINUTES, $clock - 60, $clock + 60)));
$say(['state' => 'offline']);
Collect::look($clock += 60);
is('off: nobody', 0, $last($sb)['players_most']);
$say(['up' => 5]);
Collect::look($clock += 60);
is('started anew: the number from before does not count', null, $last($sb)['players_most']);
$say(['up' => 1000]);
Collect::look($clock + 900);
$clock += 900;
is('too old: unknown', null, $last($sb)['players_most']);

// Ticks
is('only Minecraft', [true, false, false], [Measure::fits($sa), Measure::fits($sb), Measure::fits((clone $sa)->forceFill(['startup' => 'java -jar velocity.jar']))]);
is('who may', [true, false, false], [Measure::may($owner, $sa), Measure::may($helper->fresh(), $sa), Measure::may(null, $sa)]);
is('off at first', 'off', Measure::shown($owner, $sa)['state']);
$one->commands();
Measure::set($owner, $sa, true);
$one->plays($sa->uuid, ['neoforge tps' => ['Overall: 18.500 TPS (54.0 ms/tick)'], 'execute if entity @e' => ['Test passed. Count: 33']]);
$hear = function (int $time) use ($one, $say): void {
    $say();
    $one->say([$GLOBALS['sa']->uuid => ['cpu' => 1, 'memory' => 1, 'disk' => 1, 'up' => 5000]]);
    Collect::look($time);
    Measure::node($one->node->id, $time, 0.0);
};
$hear($clock += 60);
is('first Paper', ['tps', 'execute if entity @e'], array_slice($one->commands(), 0, 2));
is('it is looked for', 'searching', Measure::shown($owner, $sa)['state']);
$hear($clock += 60);
is('then NeoForge', ['neoforge tps', 'execute if entity @e'], array_values(array_unique($one->commands())));
is('found', ['asked', 'neoforge'], [Measure::shown($owner, $sa)['state'], DB::table('insix_asked')->value('way')]);
is('and kept', [18.5, 33.0], [(float) Kept::names($sa->id, 0)['ticks']->value, (float) Kept::names($sa->id, 0)['entities']->value]);
$hear($clock += 60);
is('not again before five minutes', [], $one->commands());
$one->plays($sa->uuid, []);
foreach (range(1, 3) as $i) {
    $hear($clock += 300);
}
is('silent three times: looked for anew', 'searching', Measure::shown($owner, $sa)['state']);
$one->commands();
foreach (range(1, 12) as $i) {
    $hear($clock += 60);
}
is('two rounds without an answer, then never again', ['silent', 16], [Measure::shown($owner, $sa)['state'], count($one->commands())]);
Measure::set($helper, $sa, true);
$hear($clock += 300);
is('who may not use the console any more is not asked for', [0, []], [DB::table('insix_asked')->count(), $one->commands()]);
// Servers that are off have their turn, too, or a hundred of them would stay in front of those that run
Measure::set($owner, $sa, true);
$one->say([$sa->uuid => ['state' => 'offline']]);
Collect::look($clock += 60);
Measure::node($one->node->id, $clock, 0.0);
is('off: not asked, and not first again a minute later', [[], $clock], [$one->commands(), DB::table('insix_asked')->where('server_id', $sa->id)->value('at')]);
Measure::set($owner, $sa, true);
$one->off();
$start = microtime(true);
Measure::node($one->node->id, $clock + 300, 0.0);
is('a node that is away', true, microtime(true) - $start < 6);
$one->on();

// Hours of the week, in a time zone whose clocks changed in between
$monday = (new DateTimeImmutable('2026-03-30 00:00', new DateTimeZone('Europe/Berlin')))->getTimestamp();
State::set('quarters', $monday + 40 * 86_400);
State::set('hours', $monday + 40 * 86_400);
for ($time = $monday - 14 * 86_400; $time < $monday + 7 * 86_400; $time += 3600) {
    $here = (new DateTimeImmutable("@$time"))->setTimezone(new DateTimeZone('Europe/Berlin'));
    $count = $here->format('NG') === '620' ? 30.0 : ((int) $here->format('G') === 5 ? 1.0 : 5.0);
    Strips::put(Strips::HOURS, $time, ['1:'.$sb->id => Point::pack(['n' => 60, 'on' => 60, 'cpu' => 5.0, 'cpu_most' => 5.0, 'memory' => 5.0, 'memory_most' => 5.0, 'disk' => 5.0, 'rx' => 0.0, 'tx' => 0.0, 'players' => $count, 'players_most' => (int) $count])]);
}
$heat = Heat::of($sb->id, 'people', 'Europe/Berlin', $monday + 7 * 86_400);
is('Saturday at eight in the evening, before and after the clocks changed', [30.0, 5 * 24 + 20], [$heat['most'], array_search(30.0, $heat['cells'], true)]);
is('five in the morning, every day', 7, count(array_keys($heat['cells'], 1.0, true)));
is('all hours of the week', 168, $heat['hours']);
is('elsewhere it is another hour', true, Heat::of($sb->id, 'people', 'Asia/Kolkata', $monday + 7 * 86_400)['cells'][5 * 24 + 20] !== 30.0);
is('nothing known', [0, 0.0], [($none = Heat::of(999_999, 'processor', 'UTC', time()))['hours'], $none['most']]);

// Old, gone, and a clock that is set back
$t = time();
Kept::keep($sa->id, ['frames' => 5], $t + 5000);
Kept::after($t);
is('the future is gone', 0, DB::table('insix_names')->where('seen', '>', $t)->count());
DB::table('insix_figures')->insert(['name_id' => $id, 'step' => 1, 'start' => $t - 30 * 86_400, 'data' => 'x']);
Kept::tidy($t, 365);
is('old rows go', 0, DB::table('insix_figures')->where('start', '<', $t - 20 * 86_400)->count());
$sa->delete();
Collect::forget(Strips::SERVER, $a['id']);
is('deleted with its server', [0, 0, 0], [$rows($a['id']), DB::table('insix_names')->where('server_id', $a['id'])->count(), DB::table('insix_asked')->count()]);
DB::table('insix_names')->insert(['server_id' => 999_999, 'name' => 'frames', 'seen' => $t, 'value' => 1]);
DB::table('insix_figures')->insert(['name_id' => 888_888, 'step' => 1, 'start' => $t, 'data' => 'x']);
Kept::sweep($t);
is('and the rest at night', [0, 0], [DB::table('insix_names')->where('server_id', 999_999)->count(), DB::table('insix_figures')->where('name_id', 888_888)->count()]);

// Many servers: four figures each, every five minutes, for eight days; hours for ninety.
DB::table('insix_figures')->delete();
DB::table('insix_names')->delete();
$node = FakeNode::make();
$servers = array_map(fn (int $i): array => server($node->node, $owner, ['name' => "Many $i", 'startup' => 'java -jar server.jar']), range(1, $many));
$names = ['ticks', 'chunks', 'entities', 'frames'];
$now = intdiv(time(), 300) * 300 + 10;
$point = fn (int $n): string => str_repeat(pack('vggg', 1, 19.5, 18.0, 20.0), $n);
foreach ($servers as $s) {
    foreach ($names as $name) {
        $nid = DB::table('insix_names')->insertGetId(['server_id' => $s['id'], 'name' => $name, 'seen' => $now - 300, 'value' => 1]);
        $all = [];
        for ($start = intdiv($now - 8 * 86_400, 86_400) * 86_400; $start <= $now; $start += 86_400) {
            $all[] = ['name_id' => $nid, 'step' => 1, 'start' => $start, 'data' => $point(min(288, intdiv($now - $start, 300)))];
        }
        for ($start = intdiv($now - 90 * 86_400, 604_800) * 604_800; $start <= $now; $start += 604_800) {
            $all[] = ['name_id' => $nid, 'step' => 2, 'start' => $start, 'data' => $point(min(168, intdiv($now - $start, 3600)))];
        }
        DB::table('insix_figures')->insert($all);
    }
}
DB::select('ANALYZE TABLE insix_figures, insix_names');
$size = DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())->whereIn('table_name', ['insix_figures', 'insix_names'])->sum(DB::raw('data_length + index_length')) / 1_048_576;
$write = [];
foreach ($servers as $i => $s) {
    $start = microtime(true);
    Kept::keep($s['id'], ['ticks' => 19.8, 'chunks' => 1000 + $i, 'entities' => 200, 'frames' => 50], $now);
    $write[] = (microtime(true) - $start) * 1000;
}
sort($write);
$ask = [];
foreach (array_slice($servers, 0, 50) as $s) {
    $server = Server::query()->findOrFail($s['id']);
    $start = microtime(true);
    Figures::of($server, 'day', $now);
    $ask[] = (microtime(true) - $start) * 1000;
}
sort($ask);
$said = [];
foreach ($servers as $s) {
    $said[$s['uuid']] = ['cpu' => 1, 'memory' => 1, 'disk' => 1, 'up' => 5000];
    $node->plays($s['uuid'], ['tps' => ['TPS from last 1m, 5m, 15m: 20.0, 20.0, 20.0'], 'execute if entity @e' => ['Test passed. Count: 33']]);
    Measure::set($owner, Server::query()->findOrFail($s['id']), true);
}
$node->say($said);
$time = max(time(), (int) State::get('last') + 60);
$start = microtime(true);
Collect::look($time);
$look = (microtime(true) - $start) * 1000;
DB::table('insix_names')->update(['seen' => $time - 600]);
$start = microtime(true);
Measure::node($node->node->id, $time, 0.0);
$all = (microtime(true) - $start) * 1000;
is('all of them answered', $many, DB::table('insix_asked')->where('way', 'paper')->count());
printf("%d servers with four figures: %.1f MiB (%.0f KiB for each server)\n", $many, $size, $size * 1024 / $many);
printf("handing in four: middle %.1f ms, longest %.1f ms; a day asked for: middle %.1f ms, longest %.1f ms\n", $write[intdiv($many, 2)], end($write), $ask[intdiv(count($ask), 2)], end($ask));
printf("the look of the minute with %d servers: %.0f ms; the ticks of all of them in the queue, every five minutes: %.0f ms and two seconds of waiting\n", $many, $look, $all);
is('handing in is quick', true, $write[intdiv($many, 2)] < 40);
is('asking is quick', true, $ask[intdiv(count($ask), 2)] < 60);
done();
