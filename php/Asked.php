<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Node;

/** Which servers are asked for their number of players in this minute, and where. */
final class Asked
{
    /** @param array<string, array<string, mixed>> $last by uuid; p: people, pa: when that was, pw: not before, ph: which address @param array<string, object> $servers */
    public static function players(array &$last, array $servers, Node $node, int $time): void
    {
        if (! Settings::players()) {
            return;
        }
        $due = array_filter($last, fn (array $seen): bool => $seen['s'] === 'running' && $time >= max(($seen['pa'] ?? 0) + Players::EVERY - 5, $seen['pw'] ?? 0));
        if ($due === []) {
            return;
        }
        $ids = [];
        foreach (array_keys($due) as $uuid) {
            $ids[$servers[$uuid]->id] = $uuid;
        }
        // Steam answers at a port of its own in some games.
        $ports = DB::table('server_variables')->join('egg_variables', 'egg_variables.id', '=', 'server_variables.variable_id')->whereIn('server_variables.server_id', array_keys($ids))
            ->where('egg_variables.env_variable', 'QUERY_PORT')->pluck('server_variables.variable_value', 'server_variables.server_id');
        $places = $hosts = [];
        $there = gethostbyname($node->fqdn);
        foreach ($ids as $id => $uuid) {
            $server = $servers[$uuid];
            // The addresses come from the administrator of the panel, never from the people of the server. A name that is no address is not looked up.
            $hosts[$uuid] = array_values(array_unique(array_filter([in_array($server->ip, ['0.0.0.0', '::'], true) ? null : $server->ip, $server->ip_alias, $there], fn (?string $one): bool => filter_var($one, FILTER_VALIDATE_IP) !== false)));
            $java = preg_match('/\bjava\b|\.jar\b/i', (string) $server->startup) === 1;
            $port = $java ? $server->port : (int) (is_numeric($ports[$id] ?? null) ? $ports[$id] : $server->port);
            if ($hosts[$uuid] !== [] && $port > 0 && $port < 65_536) {
                $places[$id] = ['host' => $hosts[$uuid][($last[$uuid]['ph'] ?? 0) % count($hosts[$uuid])], 'port' => $port, 'java' => $java];
            }
        }
        $found = Players::count($places);
        foreach ($ids as $id => $uuid) {
            if (isset($found[$id])) {
                $last[$uuid]['p'] = $found[$id];
                $last[$uuid]['pa'] = $time;
                // It answers the question, also after the next start and while it is off.
                $last[$uuid]['pk'] = 1;
                unset($last[$uuid]['pw']);

                continue;
            }
            // The next address in a minute; all of them silent: again in an hour, or when it starts anew.
            $last[$uuid]['ph'] = ($last[$uuid]['ph'] ?? 0) + 1;
            $young = isset($last[$uuid]['b']) && $time - $last[$uuid]['b'] < 900;
            if ($last[$uuid]['ph'] % max(1, count($hosts[$uuid])) === 0) {
                $last[$uuid]['pw'] = $time + ($young ? 60 : (isset($last[$uuid]['pa']) && $time - $last[$uuid]['pa'] < 3600 ? Players::EVERY : Players::LATER));
            }
        }
    }
}
