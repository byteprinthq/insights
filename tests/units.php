<?php

// The parts that calculate. Writes nothing and needs no database.
declare(strict_types=1);

use Insights\AdminController;
use Insights\Ended;
use Insights\Forecast;
use Insights\Happened;
use Insights\Past;
use Insights\Players;
use Insights\Point;
use Insights\Reading;
use Insights\Sizes;
use Insights\Strips;
use Insights\Unusual;

require __DIR__.'/stand.php';

// A point: 36 bytes there and back, and unknown stays unknown.
$point = ['n' => 1, 'on' => 1, 'cpu' => 12.5, 'cpu_most' => 50.0, 'memory' => 2.0 ** 30, 'memory_most' => 2.0 ** 31, 'disk' => 2.0 ** 40, 'rx' => 1024.0, 'tx' => 0.0, 'players' => 3.5, 'players_most' => 7];
is('there and back', $point, Point::unpack(Point::pack($point)));
is('size', Point::SIZE, strlen(Point::pack($point)));
$empty = ['cpu' => null, 'cpu_most' => null, 'memory' => null, 'memory_most' => null, 'disk' => null, 'rx' => null, 'tx' => null, 'players' => null, 'players_most' => null] + $point;
is('unknown is not zero', $empty, array_merge($empty, Point::unpack(Point::pack($empty))));
is('zeros are nothing', null, Point::unpack(str_repeat("\0", 36)));
is('cut off is nothing', null, Point::unpack('abc'));
is('second slot', 12.5, Point::unpack(str_repeat("\0", 36).Point::pack($point), 1)['cpu']);
is('huge numbers fit', 65_534, Point::unpack(Point::pack(['players' => 1e9, 'players_most' => 1_000_000] + $point))['players_most']);

// Several become one: averages count the time it ran, sums add up, unknown does not pull down.
$off = ['n' => 1, 'on' => 0, 'cpu' => 0.0, 'cpu_most' => 0.0, 'memory' => 0.0, 'memory_most' => 0.0, 'disk' => 5.0, 'rx' => 0.0, 'tx' => null, 'players' => 0, 'players_most' => 0];
$one = Point::merge([$point, $off]);
is('average while it ran', 12.5, $one['cpu']);
is('minutes', [2, 1], [$one['n'], $one['on']]);
is('last disk', 5.0, $one['disk']);
is('average of players over all of the time', 1.75, $one['players']);
is('sum of what is known', [1024.0, 0.0], [$one['rx'], $one['tx']]);
is('off all the time is 0', 0.0, Point::merge([$off, $off])['cpu']);
is('nothing of nothing', null, Point::merge([]));
is('merging merged is the same', Point::merge([$point, $point, $off, $off])['cpu'], Point::merge([Point::merge([$point, $point]), Point::merge([$off, $off])])['cpu']);

// Nonsense from a node.
$said = fn (array $use, string $state = 'running'): ?array => Reading::of(['state' => $state, 'utilization' => $use], 1_000_000);
foreach (['text', null, 5, [], ['state' => 'flying'], ['state' => ['running']]] as $nonsense) {
    is('nonsense '.json_encode($nonsense), null, Reading::of($nonsense, 0));
}
foreach ([-1, 'NaN', '12', 1e300, INF, NAN, [], true, null] as $value) {
    $got = $said(['cpu_absolute' => $value, 'memory_bytes' => $value, 'disk_bytes' => $value, 'uptime' => $value, 'network' => ['rx_bytes' => $value]]);
    is('impossible '.var_export($value, true), [null, null, null, null, null], [$got['cpu'], $got['memory'], $got['disk'], $got['started'], $got['rx']]);
}
is('no use at all', null, Reading::of(['state' => 'running', 'utilization' => 'x'], 0)['cpu']);
is('off is zero', 0.0, $said(['cpu_absolute' => 40], 'offline')['cpu']);
is('began', 999_940, $said(['uptime' => 60_000])['started']);

// Bytes since the last look.
is('grown', 50.0, Reading::grown(100.0, 150.0, false));
is('began anew', 20.0, Reading::grown(100.0, 20.0, true));
is('went back without a start', null, Reading::grown(100.0, 20.0, false));
is('unknown before', null, Reading::grown(null, 20.0, false));

// Two looks. [state, uptime in seconds] a minute apart; what is marked.
$film = function (array $looks, int $apart = 60): array {
    [$seen, $time, $all] = [null, 1_800_000_000, []];
    foreach ($looks as $i => [$state, $up]) {
        $now = Reading::of(['state' => $state, 'utilization' => ['uptime' => $up * 1000]], $time);
        [$seen, $marks] = Happened::of($seen, $now, $time, $i === 0 || $apart > Happened::BLIND ? null : $time - $apart);
        foreach ($marks as [$kind, $at]) {
            $all[] = $kind.'@'.($at - 1_800_000_000);
        }
        $time += $apart;
    }

    return [$all, $seen['out'] ?? null];
};
is('nothing happens', [[], null], $film([['running', 100], ['running', 160], ['running', 221], ['running', 279]]));
is('starts', [['start@50'], null], $film([['offline', 0], ['running', 10]]));
is('ends', [[], 1_800_000_060], $film([['running', 100], ['offline', 0]]));
is('began anew between two looks', [['start@30'], 1_800_000_060], $film([['running', 100], ['running', 30]]));
is('twice in a row is a crash', [['start@50', 'crash@49', 'start@110'], 1_800_000_120], $film([['running', 100], ['running', 10], ['running', 10]]));
is('after a long time nothing is guessed', [[], null], $film([['running', 100], ['offline', 0], ['running', 5]], 600));
is('without an uptime nothing is made up', [[], null], $film([['running', 0], ['running', 0], ['running', 0]]));
is('goodbye', true, Ended::goodbye(['[12:00:00] [Server thread/INFO]: Stopping the server']));
is('no goodbye', false, Ended::goodbye(['java.lang.OutOfMemoryError', 'Players online: 3']));

// The answers of the games.
$text = json_encode(['players' => ['online' => 12, 'max' => 20, 'sample' => [['name' => 'Somebody', 'id' => 'x']]]]);
$body = "\0".chr(strlen($text)).$text;
$answer = chr(strlen($body)).$body;
is('java', 12, Players::java($answer));
is('java, not all here yet', null, Players::java(substr($answer, 0, 20)));
is('java, nothing yet', null, Players::java(''));
foreach (['HTTP/1.1 400 Bad Request', "\1\1\1\1\1\1", "\xff\xff\xff\xff\xff\xff", "\5\0\3{}x"] as $nonsense) {
    is('no java '.bin2hex($nonsense), true, in_array(Players::java($nonsense), [-1, null], true));
}
foreach (['-3', '1.5', '"9"', '99999999', 'null'] as $count) {
    $t = '{"players":{"online":'.$count.'}}';
    $b = "\0".chr(strlen($t)).$t;
    is("impossible count $count", -1, Players::java(chr(strlen($b)).$b));
}
is('steam', 9, Players::steam("\xFF\xFF\xFF\xFFI\x11My server\0map\0folder\0game\0\x0a\x00\x09\x20\x00dl"));
is('steam cut off', -1, Players::steam("\xFF\xFF\xFF\xFFI\x11My server\0map"));
is('full by the highest of today', 'full', Insights\Forecast::of([1 => 50.0, 2 => 120.0], 100.0)['state']);
is('but not after a clean-up', 'unknown', Insights\Forecast::of([1 => 50.0, 2 => 120.0], 100.0, 40.0)['state']);
$run = fn (int $began): array => ['state' => 'running', 'started' => $began, 'rx' => 1, 'tx' => 1];
[$seen] = Insights\Happened::of(null, $run(1000), 5000, null);
[$seen, $marks] = Insights\Happened::of($seen, $run(5030), 5060, 5000);
is('back within a minute: it ended before it began', [[['start', 5030]], 5060, 5029], [$marks, $seen['out'], $seen['at']]);
is('steam nonsense', -1, Players::steam('hello'));

// Which step is read, and how wide a point of the chart is.
$now = 1_800_000_000;
is('hour', Strips::MINUTES, Past::step($now - 3600, $now, $now));
is('day', Strips::MINUTES, Past::step($now - 86_400, $now, $now));
is('a day long ago', Strips::QUARTERS, Past::step($now - 8 * 86_400, $now - 7 * 86_400, $now));
is('week', Strips::QUARTERS, Past::step($now - 604_800, $now, $now));
is('the week before', Strips::QUARTERS, Past::step($now - 2 * 604_800, $now - 604_800, $now));
is('a week long ago', Strips::HOURS, Past::step($now - 40 * 86_400, $now - 33 * 86_400, $now));
is('month', Strips::HOURS, Past::step($now - 30 * 86_400, $now, $now));
is('width', [60, 300, 1800, 7200, 86_400], array_map(fn (array $one): int => Past::width($one[0], 0, $one[1]), [[1, 3600], [1, 86_400], [2, 604_800], [3, 30 * 86_400], [3, 366 * 86_400]]));

// Unusual: memory full on three evenings, also when the clocks change in between (25 October 2026, Berlin).
$zone = 'Europe/Berlin';
$first = Carbon\CarbonImmutable::parse('2026-10-22 00:00', $zone);
$make = function (callable $memory, int $days = 7) use ($first): array {
    $points = [];
    for ($time = $first->getTimestamp(), $end = $first->addDays($days)->getTimestamp(); $time < $end; $time += 900) {
        $here = Carbon\CarbonImmutable::createFromTimestamp($time, 'Europe/Berlin');
        $points[$time] = ['n' => 15, 'on' => 15, 'cpu' => 20.0, 'cpu_most' => 30.0, 'memory' => $memory($here), 'memory_most' => 1.0, 'disk' => 10.0, 'rx' => 1.0, 'tx' => 1.0, 'players' => 1.0, 'players_most' => 1];
    }

    return $points;
};
$limits = ['cpu' => 100.0, 'memory' => 100.0, 'disk' => 100.0];
$look = fn (array $points, array $marks = [], ?array $was = null): array => Unusual::of($points, 900, $limits, $marks, $was, (int) array_key_first($points), (int) array_key_last($points) + 900, $zone);
is('three evenings', [['what' => 'memory', 'count' => 3, 'part' => 'evening']], $look($make(fn ($t): float => in_array($t->day, [24, 25, 26], true) && $t->hour >= 20 && $t->hour < 22 ? 97.0 : 40.0)));
is('at different times', [['what' => 'memory', 'count' => 2, 'part' => 'day']], $look($make(fn ($t): float => $t->day === 24 && $t->hour === 9 || $t->day === 26 && $t->hour === 21 ? 97.0 : 40.0)));
is('one moment is nothing', [], $look(array_map(fn (array $p): array => ['on' => 5] + $p, $make(fn ($t): float => $t->day === 24 && $t->hour === 9 && $t->minute === 15 ? 97.0 : 40.0))));
is('nothing unusual', [], $look($make(fn (): float => 40.0)));
is('no limit, never full', [], Unusual::of($make(fn (): float => 1e12), 900, ['cpu' => 0.0, 'memory' => 0.0, 'disk' => 0.0], [], null, $first->getTimestamp(), $first->addDays(7)->getTimestamp(), $zone));
is('crashes', ['what' => 'crash', 'count' => 2], $look($make(fn (): float => 40.0), [['at' => 1, 'kind' => 'crash', 'text' => null], ['at' => 2, 'kind' => 'crash', 'text' => null], ['at' => 3, 'kind' => 'stop', 'text' => null]])[0]);
$week = $make(fn (): float => 40.0);
is('more than before', [['what' => 'cpu_more', 'percent' => 100]], $look($week, [], ['cpu' => 10.0] + Point::merge(array_values($week))));
is('too little known to compare', [], $look($week, [], ['cpu' => 10.0, 'n' => 500] + Point::merge(array_values($week))));
is('a gap', [['what' => 'gap', 'minutes' => 24 * 60]], $look(array_filter($week, fn (int $t): bool => $t < $first->addDays(3)->getTimestamp() || $t >= $first->addDays(4)->startOfDay()->getTimestamp() - 3600, ARRAY_FILTER_USE_KEY)));
is('nothing known', [], Unusual::of([], 900, $limits, [], null, 0, 900, $zone));

// Forecast.
$line = fn (int $days, callable $value): array => array_combine(range(1, $days), array_map($value, range(1, $days)));
$when = Forecast::of($line(30, fn (int $d): float => 400.0 + 10 * $d), 1000);
is('straight line', ['soon', 30, 'good'], [$when['state'], $when['days'], $when['sure']]);
is('six days are too few', 'unknown', Forecast::of($line(6, fn (int $d): float => 400.0 + 10 * $d), 1000)['state']);
is('steady', 'steady', Forecast::of($line(30, fn (int $d): float => 400.0 + $d % 2), 1000)['state']);
is('shrinks', 'steady', Forecast::of($line(30, fn (int $d): float => 900.0 - 5 * $d), 1000)['state']);
is('far', 'far', Forecast::of($line(30, fn (int $d): float => 100.0 + 0.5 * $d), 1000)['state']);
is('full', 'full', Forecast::of($line(3, fn (int $d): float => 1000.0), 1000)['state']);
is('no size', 'unknown', Forecast::of($line(30, fn (int $d): float => 5.0), 0)['state']);
is('nothing', 'unknown', Forecast::of([], 100)['state']);
mt_srand(7);
$wild = Forecast::of($line(20, fn (int $d): float => 300.0 + 4 * $d + mt_rand(-150, 150)), 1000);
is('wild values are not sure', true, $wild['state'] !== 'soon' || $wild['sure'] === 'poor');
$jump = Forecast::of($line(40, fn (int $d): float => 300.0 + 5 * $d + ($d > 20 ? 100 : 0)), 1000);
is('one new server does not turn it around', true, $jump['state'] === 'soon' && $jump['days'] >= 40 && $jump['days'] <= 80 && $jump['early'] <= $jump['days']);

// Sizes.
$mib = 1_048_576;
$use = fn (array $use): object => (object) ($use + ['days' => 14, 'ran' => 14 * 1440, 'memory' => 1000.0 * $mib, 'cpu' => 60.0, 'disk' => 5000.0 * $mib, 'memory_full' => 0, 'cpu_full' => 0]);
$server = (object) ['cpu' => 100, 'memory' => 2048, 'disk' => 10_000];
is('fits', [], Sizes::advice($use([]), $server));
is('too much memory', [['memory', 'large', 1280]], array_map(fn (array $a): array => [$a['what'], $a['way'], $a['then']], Sizes::advice($use([]), (object) (['memory' => 8192] + (array) $server))));
is('too little memory', [['memory', 'small', 3072]], array_map(fn (array $a): array => [$a['what'], $a['way'], $a['then']], Sizes::advice($use(['memory' => 2047.0 * $mib, 'memory_full' => 4]), $server)));
is('two days are not often', [], Sizes::advice($use(['memory' => 2047.0 * $mib, 'memory_full' => 2]), $server));
is('too short', [], Sizes::advice($use(['days' => 6, 'memory_full' => 6]), $server));
is('hardly ran', [], Sizes::advice($use(['ran' => 600]), (object) (['memory' => 65_536] + (array) $server)));
is('no limit, no advice', [], Sizes::advice($use(['cpu_full' => 9, 'memory_full' => 9]), (object) ['cpu' => 0, 'memory' => 0, 'disk' => 0]));
is('disk nearly full', 'small', Sizes::advice($use(['disk' => 9500.0 * $mib]), $server)[0]['way']);

// Cells of a file for Excel.
is('formula', "'=1+1", AdminController::cell('=1+1'));
is('minus number stays', '-5', AdminController::cell(-5));
is('fraction', '1.5', AdminController::cell(1.5));
is('round', '100', AdminController::cell(100.0));
is('nothing', '', AdminController::cell(null));
is('a formula behind a separator some spreadsheets cut at', "lobby;'=HYPERLINK(1) a; '+1\t'@x", AdminController::cell("lobby;=HYPERLINK(1) a; +1\t@x"));
is('a new line cannot begin a line of the file', 'a =1', AdminController::cell("a\r\n=1"));
is('an ordinary name stays', 'Survival; the best - ever', AdminController::cell('Survival; the best - ever'));
// What the node counted goes into minutes without a peak, and nothing gets lost.
$share = Insights\Traffic::share(...);
is('a minute on time', [6000.0, 0.0], $share(6000.0, 0.0, 1, 60));
is('two minutes, one without a look', [6000.0, 0.0], $share(12_000.0, 0.0, 2, 120));
is('a late look keeps a rest for the next', [7200.0, 2800.0], $share(10_000.0, 0.0, 1, 100));
is('the rest goes out', [4800.0, 0.0], $share(2000.0, 2800.0, 1, 20));
is('also when nothing goes through any more', [2800.0, 0.0], $share(0.0, 2800.0, 1, 60));
is('and when nobody knows what went through', [null, 0.0], $share(null, 0.0, 1, 60));

// What Minecraft says about itself. The lines are those of the programs' own source and texts.
$said = fn (string $way, array $lines, ?string $last = null): ?array => Insights\Ticks::read($way, $lines, $last)[0] ?? null;
is('Paper', ['ticks' => 19.8], $said('paper', ["[10:00:00 INFO]: \e[38;2;255;170;0mTPS from last 1m, 5m, 15m: \e[38;2;85;255;85m20.0, \e[38;2;85;255;85m19.8, 20.0\e[m"]));
is('Purpur begins with five seconds', ['ticks' => 18.5], $said('paper', ['[10:00:00 INFO]: TPS from last 5s, 1m, 5m, 15m: 12.1, 17.0, 18.5, 20.0']));
is('a star above twenty', ['ticks' => 20.0], $said('paper', ['TPS from last 1m, 5m, 15m: *20.0, *20.0, *20.0']));
is('a comma for the point', ['ticks' => 19.8], $said('paper', ['TPS from last 1m, 5m, 15m: 20,0, 19,8, 20,0']));
is('with chunks and entities', ['ticks' => 20.0, 'entities' => 212.0, 'chunks' => 1450.0], $said('paper', ['[10:00:00 INFO]: TPS from last 1m, 5m, 15m: 20.0, 20.0, 20.0', '[10:00:00 INFO]: Test passed. Count: 212', '[10:00:00 INFO]: Chunks in minecraft:overworld:', '[10:00:00 INFO]: Total: 1000 Inactive: 1 Full: 2 Block Ticking: 3 Entity Ticking: 4', '[10:00:00 INFO]: Chunks in all listed worlds:', '[10:00:00 INFO]: Total: 1450 Inactive: 1 Full: 2 Block Ticking: 3 Entity Ticking: 4']));
is('no entity at all', ['ticks' => 20.0, 'entities' => 0.0], $said('paper', ['TPS from last 1m, 5m, 15m: 20.0, 20.0, 20.0', 'Test failed']));
is('an older game writes a comma', 5.0, $said('paper', ['TPS from last 1m, 5m, 15m: 20.0, 20.0, 20.0', '[10:00:00] [Server thread/INFO]: Test passed, count: 5'])['entities']);
is('NeoForge', ['ticks' => 19.5], $said('neoforge', ['[10:00:00] [Server thread/INFO] [minecraft/MinecraftServer]: minecraft:overworld: 20.000 TPS (0.4 ms/tick)', '[10:00:00] [Server thread/INFO] [minecraft/MinecraftServer]: Overall: 19.500 TPS (51.282 ms/tick)']));
is('Forge', ['ticks' => 20.0], $said('forge', ['[10:00:00] [Server thread/INFO]: Overall: Mean tick time: 0.513 ms. Mean TPS: 20.000']));
is('Mojang, fast enough', ['ticks' => 20.0], $said('tick', ['[10:00:00] [Server thread/INFO]: The game is running normally', '[10:00:00] [Server thread/INFO]: Target tick rate: 20.0 per second.', 'Average time per tick: 3.2ms (Target: 50.0ms)']));
is('Mojang, too slow', ['ticks' => 10.0], $said('tick', ['Target tick rate: 20.0 per second.', 'Average time per tick: 100.0ms (Target: 50.0ms)']));
is('a person who writes it is not the program', null, $said('paper', ['[10:00:00 INFO]: <Bo> TPS from last 1m, 5m, 15m: 1.0, 1.0, 1.0']));
is('another program', null, $said('neoforge', ['TPS from last 1m, 5m, 15m: 20.0, 20.0, 20.0']));
is('unknown command', null, $said('paper', ['Unknown or incomplete command. See below for error', 'tps<--[HERE]']));
is('nonsense', [null, null, null], [$said('paper', []), $said('x', ['TPS from last 1m, 5m, 15m: 20.0, 20.0, 20.0']), $said('paper', ['TPS from last 1m, 5m, 15m: NaN, NaN, NaN'])]);
is('a line without an end is over at once', null, $said('paper', ['TPS from last '.str_repeat('1m, ', 100_000).': '.str_repeat('1, ', 100_000)]));
$answer = ['[10:00:00 INFO]: TPS from last 1m, 5m, 15m: 20.0, 20.0, 20.0'];
is('the same answer is not taken twice', null, $said('paper', $answer, Insights\Ticks::read('paper', $answer, null)[1]));
is('nothing from outside is in a command', [['tps', 'execute if entity @e'], ['tick query', 'execute if entity @e']], [Insights\Ticks::commands('paper', false), Insights\Ticks::commands('tick', true)]);
is('two points become one', [3, 4.0, 1.0, 9.0], Insights\Kept::together([1, 2.0, 1.0, 3.0], [2, 5.0, 2.0, 9.0]));

done();
