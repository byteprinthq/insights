<?php

// The collector against pretended nodes, with a clock the test turns. up.sh <panel>, then this once, then down.sh.
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Insights\Collect;
use Insights\Fold;
use Insights\Marks;
use Insights\Past;
use Insights\Point;
use Insights\State;
use Insights\Strips;

require __DIR__.'/world.php';
config(['app.timezone' => 'Europe/Berlin']);
date_default_timezone_set('Europe/Berlin');

$owner = person('owner');
$one = FakeNode::make();
$two = FakeNode::make();
[$a, $b, $c] = [server($one->node, $owner), server($one->node, $owner), server($one->node, $owner)];
$d = server($two->node, $owner);

// A quiet Tuesday, 10:00:07 in Berlin.
$clock = Carbon\CarbonImmutable::parse('2026-03-10 10:00:07', 'Europe/Berlin')->getTimestamp();
$begin = $clock;
$read = fn (array $server, int $step = Strips::MINUTES, int $from = 0): array => Strips::read(Strips::SERVER, $server['id'], $step, $from, 4_000_000_000);
$marks = fn (array $server): array => array_map(fn (array $m): string => $m['kind'], Marks::of($server['id'], 0, 4_000_000_000));
$up = 1000;
$state = ['a' => ['cpu' => 50, 'memory' => 2 ** 30, 'disk' => 5 * 2 ** 30], 'b' => ['state' => 'offline', 'disk' => 7], 'c' => ['cpu' => 10, 'memory' => 5, 'disk' => 9]];
$look = function (int $after = 60, array $change = [], bool $tell = true) use (&$clock, &$up, &$state, $one, $two, $a, $b, $c, $d): void {
    $clock += $after;
    $up += $after;
    $state = array_replace_recursive($state, $change);
    $said = [];
    foreach (['a' => $a, 'b' => $b, 'c' => $c] as $name => $server) {
        $s = $state[$name];
        $on = ($s['state'] ?? 'running') !== 'offline';
        $said[$server['uuid']] = ['up' => $on ? ($s['up'] ?? $up) : 0, 'rx' => $on ? ($s['rx'] ?? $up * 100) : 0, 'tx' => $on ? $up * 10 : 0] + $s;
    }
    if ($tell) {
        $one->say($said);
        $two->say([$d['uuid'] => ['cpu' => 1, 'memory' => 1, 'disk' => 1, 'up' => $up]]);
    }
    Collect::look($clock);
};

$look(0);
is('one question to each node, and one more about its threads', ['/api/servers', '/api/system'], $one->asked());
is('threads', [16, 16], DB::table('insix_nodes')->pluck('threads')->all());
is('one row for each server and node', 6, DB::table('insix_strips')->count());
is('first look knows no traffic', null, array_values($read($a))[0]['rx']);
$look();
is('then only one', ['/api/servers'], $one->asked());
is('still one row for each', 6, DB::table('insix_strips')->count());
$points = array_values($read($a));
is('two minutes', 2, count($points));
is('values', [50.0, 1, 1, 6000.0], [$points[1]['cpu'], $points[1]['n'], $points[1]['on'], $points[1]['rx']]);
is('off is known and zero', [1, 0, 0.0, 7.0], (fn ($p) => [$p['n'], $p['on'], $p['cpu'], $p['disk']])(array_values($read($b))[1]));
$node = array_values(Strips::read(Strips::NODE, $one->node->id, Strips::MINUTES, 0, 4_000_000_000))[1];
is('the node is the sum', 60.0, $node['cpu']);
near('the node is the sum, memory', 2.0 ** 30 + 5, $node['memory'], 1e-6);

// Started twice, and late.
$rows = DB::table('insix_strips')->orderBy('kind')->orderBy('about')->pluck('data')->map(md5(...))->all();
$one->asked();
Collect::look($clock);
Collect::look($clock + 20);
Collect::look($clock - 30);
is('twice in a minute asks nobody', [], $one->asked());
is('twice in a minute changes nothing', $rows, DB::table('insix_strips')->orderBy('kind')->orderBy('about')->pluck('data')->map(md5(...))->all());
$lock = Cache::lock('insights:look', 110);
$lock->get();
Collect::now();
is('another one is at work', [], $one->asked());
$lock->release();
$look(118);
is('the minute without a look has its share of the traffic', [60, 60], (function () use ($read, $a) { $t = array_keys($read($a)); return [$t[1] - $t[0], $t[2] - $t[1]]; })());

// A node goes away and comes back.
$one->off();
$look();
$look();
is('no answer is a gap', 4, count($read($a)));
is('the other node goes on', 6, count($read($d)));
file_put_contents($one->says, 'broken');
$one->on();
$look(60, [], false);
file_put_contents($one->says, '{"error":"no"}');
$look(60, [], false);
file_put_contents($one->says, '[1,"x",null,{"configuration":7},{"configuration":{"uuid":"'.$a['uuid'].'"},"state":"dancing"}]');
$look(60, [], false);
is('nonsense is a gap too', 4, count($read($a)));
$look();
is('back again', [5, []], [count($read($a)), $marks($a)]);
is('traffic of the time nobody saw is not guessed', null, array_values($read($a))[4]['rx']);
$look();

// Nonsense numbers.
$look(60, ['a' => ['cpu' => -5, 'memory' => 1e300, 'disk' => 'x', 'rx' => 5]]);
$p = array_values($read($a))[6];
is('impossible numbers are unknown', [1, null, null, null, null], [$p['n'], $p['cpu'], $p['memory'], $p['disk'], $p['rx']]);
$look(60, ['a' => ['cpu' => 50, 'memory' => 2 ** 30, 'disk' => 5 * 2 ** 30]]);
unset($state['a']['rx']);
$look();

// Stopped by a person, by the game, by nobody.
$stamp = fn (): string => date('Y-m-d H:i:s', $clock + 30);
$pressed = function (array $server, string $event, array $with = []) use ($stamp): void {
    $id = row('activity_logs', ['event' => $event, 'ip' => '127.0.0.1', 'timestamp' => $stamp(), 'properties' => json_encode($with)]);
    row('activity_log_subjects', ['activity_log_id' => $id, 'subject_type' => (new Pterodactyl\Models\Server)->getMorphClass(), 'subject_id' => $server['id']]);
};
$pressed($a, 'server:power.stop');
$one->asked();
$look(60, ['a' => ['state' => 'offline'], 'c' => ['state' => 'offline']]);
is('the console is only asked where nobody knows why', ["/api/servers/$c[uuid]/logs"], array_values(array_diff($one->asked(), ['/api/servers'])));
is('stopped by a person', ['stop'], $marks($a));
is('nobody knows yet', [], $marks($c));
$look();
$look();
is('crashed', ['crash'], $marks($c));
file_put_contents("$one->says.$c[uuid]", '{"data":["[12:00:00] Stopping the server"]}');
$look(60, ['a' => ['state' => 'running', 'up' => 20], 'c' => ['state' => 'running', 'up' => 20]]);
is('off for less than three minutes is a restart, after a crash it is a start', [['restart'], ['crash', 'start']], [$marks($a), $marks($c)]);
unset($state['a']['up'], $state['c']['up']);
$up = 80;
$look();
$look(60, ['c' => ['state' => 'offline']]);
is('the game said goodbye', ['crash', 'start', 'stop'], $marks($c));
$pressed($a, 'server:console.command', ['command' => '/stop']);
$look(60, ['a' => ['state' => 'stopping']]);
$look(60, ['a' => ['state' => 'offline']]);
is('stop typed into the console', ['restart', 'stop'], $marks($a));
$look(60, ['a' => ['state' => 'running', 'up' => 30]]);
is('an end and a start right after are one restart', ['restart', 'restart'], $marks($a));
unset($state['a']['up']);
$up = 90;
$look();

// The hands of the clock: 29 March 2026, two o'clock becomes three.
$clock = Carbon\CarbonImmutable::parse('2026-03-29 00:58:05', 'Europe/Berlin')->getTimestamp();
for ($i = 0; $i < 185; $i++) {
    $look();
}
$night = array_keys($read($a, Strips::MINUTES, $clock - 3 * 3600));
is('no gap when the clocks go forward', [60], array_values(array_unique(array_map(fn (int $x, int $y): int => $y - $x, array_slice($night, 0, -1), array_slice($night, 1)))));
is('hours are put together', true, count($read($a, Strips::HOURS, $clock - 3 * 3600)) >= 2);
$hour = array_values($read($a, Strips::HOURS, $clock - 3 * 3600))[1];
is('an hour', [60, 60, 50.0, 6000.0 * 60], [$hour['n'], $hour['on'], $hour['cpu'], $hour['rx']]);
is('the day is there', 1, DB::table('insix_days')->where(['server_id' => $a['id'], 'day' => '2026-03-29'])->count());

// Every step tells the same, also for what is not put together yet.
$from = intdiv($clock, 3600) * 3600 - 7200;
$sum = fn (int $step): array => array_map(fn ($v) => is_float($v) ? round($v) : $v, array_intersect_key(Past::whole(Past::points(Strips::SERVER, $a['id'], $step, $from, $clock)), ['n' => 1, 'on' => 1, 'cpu' => 1, 'rx' => 1]));
is('quarters tell what minutes tell', $sum(Strips::MINUTES), $sum(Strips::QUARTERS));
is('hours tell what minutes tell', $sum(Strips::MINUTES), $sum(Strips::HOURS));

// Broken off in the middle and done again.
State::set('quarters', State::get('quarters') - 1800);
State::set('hours', State::get('hours') - 3600);
$was = DB::table('insix_strips')->where('step', '>', 1)->orderBy('step')->orderBy('kind')->orderBy('about')->orderBy('start')->pluck('data')->map(md5(...))->all();
Fold::upTo(intdiv($clock, 60) * 60);
is('done again, the same', $was, DB::table('insix_strips')->where('step', '>', 1)->orderBy('step')->orderBy('kind')->orderBy('about')->orderBy('start')->pluck('data')->map(md5(...))->all());

// Standing still for a day.
$marked = $marks($a);
$clock += 86_400;
$up = 5;
$look();
is('nothing is guessed after a day', $marked, $marks($a));
is('a day without values stays empty', 0, count(array_filter(array_keys($read($a)), fn (int $t): bool => $t > $clock - 86_000 && $t < $clock - 60)));
for ($i = 0; $i < 3; $i++) {
    $look();
}
is('all of it is put together', intdiv($clock, 900) * 900, State::get('quarters'));

// The clock runs a year ahead for some minutes and is set right again.
$count = DB::table('insix_strips')->where('step', '>', 1)->count();
$right = $clock;
$clock += 365 * 86_400;
$look();
$look();
is('a wrong clock deletes nothing', true, DB::table('insix_strips')->where('step', '>', 1)->count() >= $count);
$clock = $right;
$look();
$look();
is('what lies in the future is gone', 0, DB::table('insix_strips')->where('start', '>', $clock)->count());
is('and it goes on', $clock - $clock % 60, State::get('last'));
is('with the values from before', true, count($read($a, Strips::HOURS)) >= 2);
$clock -= 1800;
$look();
is('half an hour back', $clock - $clock % 60, max(array_keys($read($a))));

// Moved to the other node, which now answers for it. The old one may still name it.
DB::table('servers')->where('id', $c['id'])->update(['node_id' => $two->node->id]);
$look();
$clock += 60;
$two->say([$d['uuid'] => ['up' => 5000, 'cpu' => 1], $c['uuid'] => ['up' => 9, 'cpu' => 77]]);
Collect::look($clock);
is('only its own node counts', 77.0, $read($c)[$clock - $clock % 60]['cpu']);
is('moving is no crash', ['crash', 'start', 'stop'], $marks($c));

// Many on one node end at once: the node, not the games.
$many = [];
for ($i = 0; $i < 12; $i++) {
    $many[] = server($two->node, $owner);
}
$all = fn (string $state, int $up): array => array_fill_keys(array_column($many, 'uuid'), ['state' => $state, 'up' => $up]);
foreach ([['running', 500], ['running', 560], ['offline', 0], ['offline', 0], ['offline', 0]] as [$s, $u]) {
    $clock += 60;
    $two->say($all($s, $u));
    Collect::look($clock);
}
is('the node was away', ['node'], $marks($many[3]));
is('and nobody asked twelve consoles', [], array_values(array_filter($two->asked(), fn (string $p): bool => str_ends_with($p, '/logs'))));

// Suspended: the panel ended it.
$clock += 60;
$two->say($all('running', 10));
Collect::look($clock);
DB::table('servers')->where('id', $many[0]['id'])->update(['status' => 'suspended']);
$clock += 60;
$two->say($all('offline', 0));
Collect::look($clock);
is('suspended is no crash', 'stop', array_slice($marks($many[0]), -1)[0]);

// One that ends every minute fills nothing.
for ($i = 0; $i < 130; $i++) {
    Marks::add($a['id'], 'crash', $clock + $i);
}
is('at most a hundred marks in a day', true, DB::table('insix_marks')->where('server_id', $a['id'])->where('at', '>', $clock - 80_000)->count() <= 100);
Marks::add($b['id'], 'version', $clock, "Paper\n\u{202E}1.21 ".str_repeat('x', 300));
$text = DB::table('insix_marks')->where('server_id', $b['id'])->where('kind', 'version')->value('text');
is('a text without signs that turn it', [true, false], [mb_strlen($text) <= 120, str_contains($text, "\u{202E}")]);

// Deleted: nothing of it stays, and the others stay.
$others = DB::table('insix_strips')->where('about', $b['id'])->count();
Collect::forget(Strips::SERVER, $a['id']);
is('deleted', [0, 0, 0], [DB::table('insix_strips')->where(['kind' => 1, 'about' => $a['id']])->count(), DB::table('insix_days')->where('server_id', $a['id'])->count(), DB::table('insix_marks')->where('server_id', $a['id'])->count()]);
is('others stay', $others, DB::table('insix_strips')->where('about', $b['id'])->count());
DB::table('servers')->where('id', $b['id'])->delete();
Collect::sweep();
is('swept', 0, DB::table('insix_strips')->where(['kind' => 1, 'about' => $b['id']])->count());

// A game that answers no question has no number of players, also not for the time it was off.
$mute = FakeNode::make();
$web = server($mute->node, $owner);
$at = $clock + 86_400;
foreach ([['state' => 'offline'], ['state' => 'offline'], ['state' => 'running', 'up' => 5], ['state' => 'running', 'up' => 65], ['state' => 'offline']] as $says) {
    $mute->say([$web['uuid'] => $says]);
    Collect::look($at += 60);
}
is('players of a game that answers nothing', [null, null, null, null, null], array_column(array_values($read($web, Strips::MINUTES, $at - 300)), 'players'));

// One that did answer has nobody on it while it is off.
$game = server($mute->node, $owner);
$port = (int) DB::table('allocations')->where('server_id', $game['id'])->value('port');
$answers = proc_open([PHP_BINARY, __DIR__.'/answers.php', (string) $port], [], $pipes);
usleep(1_000_000);
foreach ([['state' => 'running', 'up' => 600], ['state' => 'offline'], ['state' => 'running', 'up' => 5]] as $says) {
    $mute->say([$game['uuid'] => $says]);
    Collect::look($at += 60);
}
proc_terminate($answers, 9);
proc_close($answers);
is('players of a game that answers: counted, nobody while it is off, counted again after the start', [2, 0, 2], array_column(array_values($read($game, Strips::MINUTES, $at - 179)), 'players'));

// What the node counted is in the total, whenever the looks came; a minute without a look gets its share of it.
$counted = function (array $looks) use ($mute, $owner, &$at, $read): array {
    $late = server($mute->node, $owner);
    $began = $at;
    foreach ($looks as [$after, $rx, $up]) {
        $mute->say([$late['uuid'] => ['state' => 'running', 'up' => $up, 'rx' => $rx, 'tx' => intdiv($rx, 2)]]);
        Collect::look($at += $after);
    }
    $rows = $read($late, Strips::MINUTES, $began);

    return [array_column($rows, 'rx'), (float) array_sum(array_column($rows, 'rx')), (float) array_sum(array_column($rows, 'tx'))];
};
$at = intdiv($at, 3600) * 3600 + 3600;
// 100 bytes a second all the time; one minute has no look.
[$rows, $rx, $tx] = $counted([[60, 0, 600], [60, 6000, 660], [120, 18_000, 780], [60, 24_000, 840]]);
is('a skipped minute gets its share', [null, 6000.0, 6000.0, 6000.0, 6000.0], $rows);
is('the total is what was counted', [24_000.0, 12_000.0], [$rx, $tx]);
// A look 40 seconds late, then one that is early by that: no peak that was not there, and nothing lost.
[$rows, $rx] = $counted([[60, 0, 600], [60, 6000, 660], [100, 16_000, 760], [20, 18_000, 780], [60, 24_000, 840], [60, 30_000, 900]]);
is('a late look draws no peak', true, max(array_map('floatval', $rows)) <= 7200.0);
is('and loses nothing', 30_000.0, $rx);
// The server starts anew in a minute nobody looked: its counter begins at 0, and every byte counts once.
[$rows, $rx] = $counted([[60, 0, 600], [60, 6000, 660], [120, 3000, 30], [60, 9000, 90]]);
is('after a new start the counter is counted once', 15_000.0, $rx);
is('and without a peak', true, max(array_map('floatval', $rows)) <= 7200.0);

// No table yet, or not any more: the scheduler goes on.
is('waits', true, Collect::waits());
Illuminate\Support\Facades\Schema::rename('insix_state', 'insix_state_x');
is('waits without tables', false, Collect::waits());
Illuminate\Support\Facades\Schema::rename('insix_state_x', 'insix_state');
Illuminate\Support\Facades\Schema::rename('insix_strips', 'insix_strips_x');
is('a server deleted without tables', null, Collect::forget(Strips::SERVER, 1));
Illuminate\Support\Facades\Schema::rename('insix_strips_x', 'insix_strips');
done();
