<?php

declare(strict_types=1);

namespace Insights;

/**
 * What a Minecraft server can be asked about how smoothly it runs, and how its answers read. No program answers all four questions, so they are tried one
 * after the other until one is understood. The answers are taken from the programs themselves: Paper's TicksPerSecondCommand and ChunkDebugCommand,
 * the texts "commands.neoforge.tps", "commands.forge.tps" and Mojang's own "commands.tick.query".
 */
final class Ticks
{
    /** In the order they are tried: Paper and what comes from it, NeoForge, Forge, and Mojang's own command that Fabric has as well. */
    public const array WAYS = ['paper', 'neoforge', 'forge', 'tick'];

    private const array ASK = ['paper' => 'tps', 'neoforge' => 'neoforge tps', 'forge' => 'forge tps', 'tick' => 'tick query'];

    /** What a line begins with: colours, and the time and place a log puts before it. */
    private const string BEFORE = '/^(?:\[[^\]]{1,60}\]:? ?){1,4}(?:: )?/';

    /** @return list<string> nothing in it comes from people */
    public static function commands(string $way, bool $chunks): array
    {
        // All entities of all worlds. Counting changes nothing.
        return [self::ASK[$way], 'execute if entity @e', ...($way === 'paper' && $chunks ? ['paper chunkinfo'] : [])];
    }

    /**
     * The newest answer in the last lines of the console.
     *
     * @param  list<string>  $lines
     * @param  string|null  $last  the mark of the answer before, so that an old one is not taken twice
     * @return array{array<string, float>, string}|null figures by name, and the mark of this answer
     */
    public static function read(string $way, array $lines, ?string $last): ?array
    {
        $lines = array_map(self::plain(...), $lines);
        for ($at = count($lines) - 1; $at >= 0; $at--) {
            $ticks = self::ticks($way, $lines, $at);
            if ($ticks === null) {
                continue;
            }
            // The whole line with its time; two answers in the same second with the same numbers do not come, they are minutes apart.
            $mark = sha1($lines[$at].'|'.($lines[$at + 1] ?? ''));
            if ($mark === $last) {
                return null;
            }

            return [['ticks' => $ticks] + self::rest(array_slice($lines, $at + 1)), $mark];
        }

        return null;
    }

    private static function plain(string $line): string
    {
        return trim(mb_substr(mb_scrub((string) preg_replace('/\e\][^\x07\e]*(?:\x07|\e\\\\)|\e\[[0-9;?]*[A-Za-z]|§.|[\x00-\x1f]/u', '', mb_scrub(substr($line, 0, 2000)))), 0, 400));
    }

    /** A person can write "TPS from last ..." into the chat: only a line where the program itself speaks begins with it. */
    private static function said(string $line): string
    {
        return (string) preg_replace(self::BEFORE, '', $line);
    }

    /** @param list<string> $lines */
    private static function ticks(string $way, array $lines, int $at): ?float
    {
        $line = self::said($lines[$at]);
        $value = match ($way) {
            'paper' => self::average($line),
            'neoforge' => preg_match('~^Overall: ([\d.,]+) TPS \([\d.,]+ ms/tick\)$~D', $line, $got) === 1 ? self::number($got[1]) : null,
            'forge' => preg_match('/^Overall ?: Mean tick time: [\d.,]+ ms\. Mean TPS: ([\d.,]+)$/D', $line, $got) === 1 ? self::number($got[1]) : null,
            'tick' => self::mojang($line, self::said($lines[$at + 1] ?? '')),
            default => null,
        };

        return $value !== null && $value >= 0 && $value <= 10_000 ? $value : null;
    }

    /** "TPS from last 1m, 5m, 15m: 20.0, 19.8, 20.0"; Purpur begins with 5s, some put a star before what is above 20. The five minutes are ours. */
    private static function average(string $line): ?float
    {
        if (preg_match('/^TPS from last ((?:\d{1,3}[smh](?:, )?){1,6}): ((?:\*?[\d.,]+?(?:, |$)){1,6})/D', $line, $got) !== 1) {
            return null;
        }
        $values = array_combine(array_slice($names = explode(', ', $got[1]), 0, $many = min(count($names), count($all = explode(', ', trim($got[2], ', '))))), array_slice($all, 0, $many));

        return self::number(ltrim((string) ($values['5m'] ?? end($values)), '*'));
    }

    /** "Target tick rate: 20.0 per second.", then "Average time per tick: 3.2ms (Target: 50.0ms)". As fast as wanted, or as fast as it can. */
    private static function mojang(string $line, string $next): ?float
    {
        if (preg_match('/^Target tick rate: ([\d.,]+) per second\b/', $line, $wanted) !== 1 || preg_match('/^Average time per tick: ([\d.,]+) ?ms/', $next, $took) !== 1) {
            return null;
        }
        [$rate, $time] = [self::number($wanted[1]), self::number($took[1])];

        return $rate === null || $time === null ? null : ($time <= 0 ? $rate : min($rate, 1000 / $time));
    }

    /** @param list<string> $lines those after the ticks @return array<string, float> */
    private static function rest(array $lines): array
    {
        $found = [];
        foreach ($lines as $at => $line) {
            $line = self::said($line);
            // "Test failed" is what it says when there is not one.
            if (! isset($found['entities']) && preg_match('/^Test (?:passed(?:\.|,)? count: (\d{1,9})|failed)$/iD', $line, $got) === 1) {
                $found['entities'] = (float) ($got[1] ?? 0);
            } elseif (preg_match('/^Chunks in all listed worlds:$/D', $line) === 1 && preg_match('/^Total: (\d{1,9})\b/', self::said($lines[$at + 1] ?? ''), $got) === 1) {
                $found['chunks'] = (float) $got[1];
            }
        }

        return $found;
    }

    /** Some servers write a comma for the point. */
    private static function number(string $text): ?float
    {
        $text = str_replace(',', '.', $text);

        return is_numeric($text) ? (float) $text : null;
    }
}
