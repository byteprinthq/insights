<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\Node;
use Throwable;

/** Questions to the nodes, several at the same time. */
final class Ask
{
    private const int AT_ONCE = 10;

    /**
     * Every server of these nodes, with one question to each node, however many servers it has.
     *
     * @param Collection<int, Node> $nodes
     * @return iterable<int, array<string, mixed>> by the id of the node: what it said about each server, by uuid. Silent nodes are missing.
     */
    public static function servers(Collection $nodes): iterable
    {
        foreach (self::many($nodes->mapWithKeys(fn (Node $node): array => [$node->id => [$node, '/api/servers']])->all()) as $id => $all) {
            // A node without servers says []; anything that is no list is no answer.
            if (! array_is_list($all)) {
                continue;
            }
            $servers = [];
            foreach ($all as $one) {
                if (is_array($one) && is_string($one['configuration']['uuid'] ?? null)) {
                    // The rest, with the variables of the server, is left where it is.
                    $servers[$one['configuration']['uuid']] = ['state' => $one['state'] ?? null, 'utilization' => $one['utilization'] ?? null];
                }
            }
            unset($all);
            yield $id => $servers;
        }
    }

    /** How many threads the processors have. @param Collection<int, Node> $nodes @return array<int, int> */
    public static function threads(Collection $nodes): array
    {
        $threads = [];
        foreach (self::many($nodes->mapWithKeys(fn (Node $node): array => [$node->id => [$node, '/api/system?v=2']])->all()) as $id => $answer) {
            $count = $answer['system']['cpu_threads'] ?? null;
            if (is_int($count) && $count > 0 && $count <= 4096) {
                $threads[$id] = $count;
            }
        }

        return $threads;
    }

    /** Commands for the console, all servers at the same time. @param array<int, array{Node, string, list<string>}> $servers @return list<int> those that took them */
    public static function say(array $servers): array
    {
        $told = [];
        foreach (array_chunk($servers, self::AT_ONCE, true) as $some) {
            $got = Http::pool(fn ($pool): array => array_map(
                fn (int $id): mixed => $pool->as((string) $id)->withToken($some[$id][0]->getDecryptedKey())->acceptJson()->timeout(5)->connectTimeout(3)
                    ->withOptions(['verify' => App::isProduction()])->post($some[$id][0]->getConnectionAddress()."/api/servers/{$some[$id][1]}/commands", ['commands' => $some[$id][2]]),
                array_keys($some),
            ));
            foreach ($got as $id => $answer) {
                if ($answer instanceof Response && $answer->successful()) {
                    $told[] = (int) $id;
                }
            }
            // Nobody there: the rest of this node would only wait as long.
            if ($told === [] && array_all($got, fn (mixed $one): bool => ! $one instanceof Response)) {
                break;
            }
        }

        return $told;
    }

    /** The last lines of the console. @param array<int, array{Node, string}> $servers node and uuid @return array<int, list<string>> */
    public static function lines(array $servers, int $size = 60): array
    {
        $lines = [];
        foreach (self::many(array_map(fn (array $one): array => [$one[0], "/api/servers/$one[1]/logs?size=$size"], $servers)) as $id => $answer) {
            $lines[$id] = array_values(array_filter((array) ($answer['data'] ?? []), is_string(...)));
        }

        return $lines;
    }

    /** @param array<int, array{Node, string}> $questions @return iterable<int, array<array-key, mixed>> */
    private static function many(array $questions): iterable
    {
        foreach (array_chunk($questions, self::AT_ONCE, true) as $some) {
            $got = Http::pool(fn ($pool): array => array_map(
                fn (int $id): mixed => $pool->as((string) $id)->withToken($some[$id][0]->getDecryptedKey())->acceptJson()->timeout(8)->connectTimeout(3)
                    ->withOptions(['verify' => App::isProduction()])->get($some[$id][0]->getConnectionAddress().$some[$id][1]),
                array_keys($some),
            ));
            foreach (array_keys($got) as $id) {
                $answer = $got[$id];
                // One answer after the other, so that never all of them are unpacked at once.
                unset($got[$id]);
                try {
                    $json = $answer instanceof Response && $answer->successful() ? json_decode($answer->body(), true, 32) : null;
                } catch (Throwable) {
                    $json = null;
                }
                unset($answer);
                if (is_array($json)) {
                    yield (int) $id => $json;
                }
            }
        }
    }
}
