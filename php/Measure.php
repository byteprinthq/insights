<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Asks Minecraft servers how smoothly they run, but only those somebody switched it on for: every question leaves some lines in the console. One job for each
 * node, with all of its servers at the same time, in the queue: a slow node holds up nobody.
 */
final class Measure implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public const int EVERY = 300;

    /** Rounds through all ways before it is said that this server does not answer. */
    private const int ROUNDS = 2;

    /** Servers of a node in one go. What is left is asked a minute later. */
    private const int AT_ONCE = 100;

    public int $tries = 1;

    public int $timeout = 60;

    public string $queue = 'standard';

    public int $uniqueFor = 180;

    public function __construct(private readonly int $node) {}

    public function uniqueId(): string
    {
        return (string) $this->node;
    }

    /** Inside the look of every minute: one small question to our own table, and nothing at all where nobody wants it. */
    public static function due(int $time): void
    {
        $nodes = DB::table('insix_asked')->join('servers', 'servers.id', '=', 'insix_asked.server_id')->where('insix_asked.at', '<=', $time - self::EVERY + 20)
            ->where(fn ($query) => $query->where('way', '!=', 'none')->orWhereNull('way'))->distinct()->pluck('servers.node_id');
        foreach ($nodes as $node) {
            self::dispatch((int) $node);
        }
    }

    public function handle(): void
    {
        if (Schema::hasTable('insix_asked')) {
            self::node($this->node, time());
        }
    }

    /** @param float $wait seconds the games have for their answer */
    public static function node(int $id, int $time, float $wait = 2.0): void
    {
        $node = Node::query()->find($id);
        $last = (array) json_decode((string) DB::table('insix_nodes')->where('node_id', $id)->where('seen', '>', $time - Happened::BLIND)->value('last'), true);
        $rows = DB::table('insix_asked')->where('at', '<=', $time - self::EVERY + 20)->where(fn ($query) => $query->where('way', '!=', 'none')->orWhereNull('way'))
            ->whereIn('server_id', DB::table('servers')->where('node_id', $id)->select('id'))->orderBy('at')->limit(self::AT_ONCE)->get()->keyBy('server_id');
        if ($node === null || $rows->isEmpty()) {
            return;
        }
        $servers = Server::query()->whereIn('id', $rows->keys())->get()->keyBy('id');
        $people = User::query()->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');
        $ask = $ways = $later = [];
        foreach ($rows as $row) {
            $server = $servers[$row->server_id];
            // What the person may no longer do by hand does not happen for them by itself either.
            if (! self::may($people[$row->user_id] ?? null, $server)) {
                DB::table('insix_asked')->where('server_id', $server->id)->delete();

                continue;
            }
            $seen = $last[$server->uuid] ?? null;
            // A server that has just started has other things to do.
            if (($seen['s'] ?? null) !== 'running' || $server->status !== null || $time - ($seen['b'] ?? 0) < 120) {
                $later[] = $server->id;

                continue;
            }
            $ways[$server->id] = $row->way ?? Ticks::WAYS[$row->tries % count(Ticks::WAYS)];
            // The chunks take ten lines of the console, so they are asked every second time, and only a server that is known to answer.
            $ask[$server->id] = [$node, $server->uuid, Ticks::commands($ways[$server->id], $row->way !== null && intdiv($time, self::EVERY) % 2 === 0)];
        }
        // They had their turn, too: a hundred servers that are off would otherwise stay in front of those that run.
        DB::table('insix_asked')->whereIn('server_id', $later)->update(['at' => $time]);
        $sent = Ask::say($ask);
        DB::table('insix_asked')->whereIn('server_id', array_keys($ways))->update(['at' => $time]);
        if ($sent === []) {
            return;
        }
        usleep((int) ($wait * 1e6));
        $lines = Ask::lines(array_map(fn (array $one): array => [$one[0], $one[1]], array_intersect_key($ask, array_flip($sent))), 100);
        foreach ($lines as $server => $some) {
            self::heard($rows[$server], $ways[$server], Ticks::read($ways[$server], $some, $rows[$server]->last), $time);
        }
    }

    /** @param array{array<string, float>, string}|null $answer */
    private static function heard(object $row, string $way, ?array $answer, int $time): void
    {
        $change = match (true) {
            $answer !== null => ['way' => $way, 'tries' => 0, 'told' => $time, 'last' => $answer[1]],
            // Known, but silent three times: perhaps another program runs there now, so it is looked for anew.
            $row->way !== null => $row->tries >= 2 ? ['way' => null, 'tries' => 0] : ['tries' => $row->tries + 1],
            $row->tries + 1 >= self::ROUNDS * count(Ticks::WAYS) => ['way' => 'none', 'tries' => 0],
            // The next way in a minute, not only in five.
            default => ['tries' => $row->tries + 1, 'at' => $time - self::EVERY + 60],
        };
        DB::table('insix_asked')->where('server_id', $row->server_id)->update($change);
        if ($answer !== null) {
            Kept::keep($row->server_id, $answer[0], $time);
        }
    }

    public static function may(?User $user, Server $server): bool
    {
        return $user !== null && $user->can('ext.insights.view', $server) && $user->can('control.console', $server) && Allowed::open($server);
    }

    /** Only Minecraft knows these questions. Another program would get a line it does not understand. */
    public static function fits(Server $server): bool
    {
        return preg_match('/\bjava\b|\.jar\b/i', (string) $server->startup) === 1 && preg_match('/velocity|bungee|waterfall/i', (string) $server->startup.' '.$server->egg?->name) !== 1;
    }

    /** @return array{on: bool, state: string, told: int|null}|null for the page; null: this person cannot switch it, or it is no such game */
    public static function shown(User $user, Server $server): ?array
    {
        if (! self::fits($server) || ! self::may($user, $server)) {
            return null;
        }
        $row = DB::table('insix_asked')->where('server_id', $server->id)->first();

        return ['on' => $row !== null, 'state' => match (true) {
            $row === null => 'off',
            $row->way === 'none' => 'silent',
            $row->way === null => 'searching',
            default => 'asked',
        }, 'told' => $row === null || $row->told === 0 ? null : $row->told];
    }

    public static function set(User $user, Server $server, bool $on): void
    {
        DB::table('insix_asked')->where('server_id', $server->id)->delete();
        if ($on) {
            DB::table('insix_asked')->insertOrIgnore(['server_id' => $server->id, 'user_id' => $user->id]);
        }
    }
}
