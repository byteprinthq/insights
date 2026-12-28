<?php

// Every address of the installed extension on a test panel: who gets in, who does not, ranges that make no sense, the files.
// Makes three people and two servers with names of their own and takes them away again, also when something goes wrong.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Insights\Collect;
use Insights\Fold;
use Insights\Insights;
use Insights\Marks;
use Insights\Point;
use Insights\Strips;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require __DIR__.'/stand.php';
foreach ([Illuminate\Routing\Middleware\ThrottleRequests::class, Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class] as $limit) {
    $app->bind($limit, fn () => new class
    {
        public function handle($request, $next)
        {
            return $next($request);
        }
    });
}

$tag = Str::lower(Str::random(8));
$people = $made = $places = [];
$person = function (string $name, bool $admin = false) use ($tag, &$people): User {
    return $people[] = User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "insights-$name-$tag", 'email' => "$name-$tag@example.test", 'name_first' => 'T', 'name_last' => 'T', 'password' => bcrypt(Str::random(40)), 'language' => 'en', 'root_admin' => $admin]);
};
$model = Server::query()->firstOrFail();
$server = function (User $owner, string $name) use ($tag, $model, &$made, &$places): Server {
    $places[] = $place = DB::table('allocations')->insertGetId(['node_id' => $model->node_id, 'ip' => '127.0.0.9', 'port' => random_int(40_000, 60_000)]);
    $new = $model->replicate();
    $uuid = (string) Str::uuid();
    $new->forceFill(['uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'external_id' => null, 'name' => $name, 'owner_id' => $owner->id, 'allocation_id' => $place, 'status' => null, 'memory' => 1024, 'disk' => 5000, 'cpu' => 100])->saveQuietly();
    DB::table('allocations')->where('id', $place)->update(['server_id' => $new->id]);

    return $made[] = $new->fresh();
};
try {
    [$admin, $owner, $helper, $stranger] = [$person('admin', true), $person('owner'), $person('helper'), $person('stranger')];
    $mine = $server($owner, "=1+1 $tag");
    $other = $server($stranger, "Other $tag");
    $url = fn (Server $s, string $more = ''): string => "/api/client/servers/$s->uuid/extensions/insights$more";
    $subuser = Subuser::query()->forceCreate(['user_id' => $helper->id, 'server_id' => $mine->id, 'permissions' => ['websocket.connect']]);

    $first = ask($owner, $url($mine));
    if (($first[1]['errors'][0]['code'] ?? null) === 'PagesAgreementRequired') {
        throw new RuntimeException('Not tried: Pages holds everybody on this panel until they agree to a page. Try again without such a page.');
    }
    is('owner', 200, $first[0]);
    is('owner, box', 200, ask($owner, $url($mine, '/box'))[0]);
    is('administrator', 200, ask($admin, $url($mine))[0]);
    is('helper without the right', [403, 403], [ask($helper, $url($mine))[0], ask($helper, $url($mine, '/box'))[0]]);
    $subuser->forceFill(['permissions' => ['websocket.connect', 'ext.insights.view']])->save();
    is('helper with the right', [200, 200], [ask($helper, $url($mine))[0], ask($helper, $url($mine, '/box'))[0]]);
    is('the right counts for one server only', 404, ask($helper, $url($other))[0]);
    is('a stranger', [404, 404], [ask($stranger, $url($mine))[0], ask($stranger, $url($mine, '/box'))[0]]);
    is('the owner at another server', 404, ask($owner, $url($other))[0]);
    // The figures for other extensions, the hours of the week and the switch for the ticks
    foreach (['/figures', '/figures?range=week', '/heat?what=processor&zone=UTC', '/heat?what=people&zone=Asia/Kolkata'] as $path) {
        is("who sees $path", [200, 200, 200, 404, 404], [ask($owner, $url($mine, $path))[0], ask($admin, $url($mine, $path))[0], ask($helper, $url($mine, $path))[0], ask($stranger, $url($mine, $path))[0], ask($helper, $url($other, $path))[0]]);
    }
    is('nonsense is refused', [422, 422, 422], [ask($owner, $url($mine, '/figures?range=year'))[0], ask($owner, $url($mine, '/heat?what=disk'))[0], ask($owner, $url($mine, '/heat?zone=Mars'))[0]]);
    is('the switch only for a game that answers', 422, ask($owner, $url($mine, '/ticks'), ['on' => true], 'PUT')[0]);
    $mine->forceFill(['startup' => 'java -jar server.jar'])->saveQuietly();
    is('the switch', [200, 403, 404], [ask($owner, $url($mine, '/ticks'), ['on' => true], 'PUT')[0], ask($helper, $url($mine, '/ticks'), ['on' => true], 'PUT')[0], ask($stranger, $url($mine, '/ticks'), ['on' => true], 'PUT')[0]]);
    is('seen by who may use the console', ['searching', null], [ask($owner, $url($mine))[1]['ticks']['state'] ?? null, ask($helper, $url($mine))[1]['ticks'] ?? null]);
    is('and off again', ['off', 0], [ask($owner, $url($mine, '/ticks'), ['on' => false], 'PUT')[1]['state'] ?? null, DB::table('insix_asked')->where('server_id', $mine->id)->count()]);
    is('written down', ['server:insights.ticks_off', 'server:insights.ticks_on'], DB::table('activity_logs')->where('event', 'like', 'server:insights.ticks%')->where('actor_id', $owner->id)->orderBy('event')->pluck('event')->all());
    is('the installed extension answers other extensions', [true, null, 1], [is_array(event('insights.figures', [$owner, $mine, 'day'])[0] ?? null), event('insights.figures', [$stranger, $mine, 'day'])[0] ?? null, event('insights.keep', [$mine, ['frames' => 59.5]])[0] ?? null]);
    $subuser->forceFill(['permissions' => ['websocket.connect']])->save();
    is('a helper who lost the right', [403, 403, 403, null], [ask($helper, $url($mine, '/figures'))[0], ask($helper, $url($mine, '/heat'))[0], ask($helper, $url($mine, '/ticks'), ['on' => true], 'PUT')[0], event('insights.figures', [$helper->fresh(), $mine->fresh(), 'day'])[0] ?? null]);
    $subuser->forceFill(['permissions' => ['websocket.connect', 'ext.insights.view']])->save();
    is('a server that does not exist', 404, ask($owner, '/api/client/servers/'.Str::uuid().'/extensions/insights')[0]);
    foreach (['', '/nodes/'.$model->node_id, '/busiest', '/sizes', '/download/servers', '/download/nodes', '/download/sizes'] as $path) {
        is("panel$path is not for owners", 403, ask($owner, "/api/admin/extensions/insights$path")[0]);
        is("panel$path is for administrators", 200, ask($admin, "/api/admin/extensions/insights$path")[0]);
    }
    $app->forgetScopedInstances();
    $app['auth']->forgetGuards();
    $guest = Illuminate\Http\Request::create($url($mine), 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    $app->instance('request', $guest);
    is('a guest', 401, $kernel->handle($guest)->getStatusCode());

    // Ranges that make no sense
    $now = time();
    foreach ([['range' => 'century'], ['range' => 'own'], ['range' => 'own', 'from' => $now - 100, 'to' => $now - 5000], ['range' => 'own', 'from' => 'x', 'to' => 'y'], ['range' => 'own', 'from' => $now + 5000, 'to' => $now + 9000], ['range' => ['day']], ['zone' => "Mars/Olympus' OR 1=1"], ['range' => 'own', 'from' => -5, 'to' => $now]] as $body) {
        is('refused: '.json_encode($body), 422, ask($owner, $url($mine), $body)[0]);
    }
    is('ten years become one', true, (fn (array $a): bool => $a['to'] - $a['from'] <= 367 * 86_400)(ask($owner, $url($mine), ['range' => 'own', 'from' => $now - 315_360_000, 'to' => $now])[1]));
    foreach (['by=name', 'days=2', 'by=cpu;drop'] as $query) {
        is("refused: $query", 422, ask($admin, "/api/admin/extensions/insights/busiest?$query")[0]);
    }
    is('no other file', 404, ask($admin, '/api/admin/extensions/insights/download/users')[0]);
    is('no such node', 404, ask($admin, '/api/admin/extensions/insights/nodes/999999')[0]);

    // Values of the last two hours with a gap of half an hour, and the day in the lists
    $minute = intdiv($now, 60) * 60;
    for ($i = 120; $i > 0; $i--) {
        if ($i < 80 && $i > 50) {
            continue;
        }
        Strips::put(Strips::MINUTES, $minute - $i * 60, ['1:'.$mine->id => Point::pack(['n' => 1, 'on' => 1, 'cpu' => 50.0, 'cpu_most' => 60.0, 'memory' => 2.0 ** 29, 'memory_most' => 2.0 ** 29, 'disk' => 2.0 ** 30, 'rx' => 600.0, 'tx' => 60.0, 'players' => 3.0, 'players_most' => 3])]);
    }
    [, $got, $took] = ask($owner, $url($mine), ['range' => 'own', 'from' => $minute - 7200, 'to' => $minute]);
    is('91 known minutes, none invented', 91, array_sum(array_column($got['rows'], 1)));
    is('the gap has no row', [], array_values(array_filter($got['rows'], fn (array $r): bool => $r[0] > $minute - 79 * 60 && $r[0] < $minute - 51 * 60)));
    is('bytes in a second', [10, 1], [(int) round($got['rows'][3][8]), (int) round($got['rows'][3][9])]);
    // The only names in it are those of figures, and these have a fixed shape.
    is('no names of players anywhere', false, str_contains((string) json_encode(array_diff_key($got, ['own' => 0])), 'name'));
    is('nothing but figures in what others handed in', [], array_values(array_filter($got['own'], fn (array $one): bool => array_diff(array_keys($one), ['name', 'label', 'step', 'rows']) !== [] || preg_match('/^[a-z0-9]+(:[a-z0-9_-]+)?$/', $one['name']) !== 1)));
    Marks::add($mine->id, 'crash', $minute - 600);
    is('the crash is there', ['crash'], array_column(ask($owner, $url($mine))[1]['marks'], 'kind'));
    is('and not at the other server', [], ask($stranger, $url($other))[1]['marks']);
    DB::table('insix_days')->insert(['server_id' => $mine->id, 'day' => Fold::day($now), 'known' => 91, 'on' => 91, 'cpu' => 50, 'cpu_full' => 0, 'memory_full' => 0, 'crashes' => 1]);
    $file = ask($admin, '/api/admin/extensions/insights/download/servers', ['days' => 1])[1];
    is('a name like a formula is only a name in the file', [true, false], [str_contains((string) $file, "'=1+1 $tag"), str_contains((string) $file, "\n=1+1") || str_contains((string) $file, ',=1+1')]);
    $past = Insights::past($mine, now()->subHours(3), now());
    is('public class: past', true, count($past) > 0);
    is('public class: marks', 1, count(Insights::marks($mine, now()->subHours(3), now())));

    // Deleted through the panel's own model: nothing stays.
    $mine->delete();
    is('deleted with the server', [0, 0, 0], [DB::table('insix_strips')->where(['kind' => 1, 'about' => $mine->id])->count(), DB::table('insix_days')->where('server_id', $mine->id)->count(), DB::table('insix_marks')->where('server_id', $mine->id)->count()]);
} finally {
    foreach ($made as $one) {
        Subuser::query()->where('server_id', $one->id)->delete();
        DB::table('servers')->where('id', $one->id)->delete();
        Collect::forget(Strips::SERVER, $one->id);
    }
    DB::table('allocations')->whereIn('id', $places)->delete();
    foreach ($people as $one) {
        DB::table('users')->where('id', $one->id)->delete();
    }
}
done();
