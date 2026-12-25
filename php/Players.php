<?php

declare(strict_types=1);

namespace Insights;

/**
 * How many people play, and nothing else about them. The game itself is asked the question every game asks before its server list shows a server: the one of
 * Minecraft Java Edition, or the one of Steam (A2S_INFO). Neither the node nor the console has to do anything for it. All servers are asked at the same time.
 */
final class Players
{
    /** Asked again after so many seconds, and after so many when nothing answered. */
    public const int EVERY = 300;

    public const int LATER = 3600;

    /** An older number is not shown as today's. */
    public const int FRESH = 390;

    private const int AT_ONCE = 200;

    private const int LONGEST = 600_000;

    /**
     * @param array<int, array{host: string, port: int, java: bool}> $places
     * @return array<int, int> those that answered
     */
    public static function count(array $places, float $seconds = 2.5): array
    {
        $found = [];
        foreach (array_chunk($places, self::AT_ONCE, true) as $some) {
            $found += self::some($some, $seconds);
        }

        return $found;
    }

    /** @param array<int, array{host: string, port: int, java: bool}> $places @return array<int, int> */
    private static function some(array $places, float $seconds): array
    {
        $lines = $told = $heard = $found = [];
        foreach ($places as $id => ['host' => $host, 'port' => $port, 'java' => $java]) {
            $address = str_contains($host, ':') ? "[$host]" : $host;
            $line = @stream_socket_client(($java ? 'tcp' : 'udp')."://$address:$port", $code, $problem, $seconds, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
            if ($line !== false) {
                stream_set_blocking($line, false);
                $lines[$id] = $line;
                $heard[$id] = '';
            }
        }
        $until = microtime(true) + $seconds;
        while ($lines !== [] && ($left = $until - microtime(true)) > 0) {
            $read = array_intersect_key($lines, $told);
            $write = array_diff_key($lines, $told);
            $none = null;
            if (@stream_select($read, $write, $none, 0, (int) (min($left, 0.5) * 1e6)) === false) {
                break;
            }
            foreach (array_keys($write) as $id) {
                $told[$id] = true;
                $question = $places[$id]['java'] ? self::hello($places[$id]['host'], $places[$id]['port']) : self::ask();
                if (@fwrite($lines[$id], $question) === false) {
                    fclose($lines[$id]);
                    unset($lines[$id]);
                }
            }
            foreach (array_keys($read) as $id) {
                $part = @fread($lines[$id], 65_536);
                $java = $places[$id]['java'];
                $heard[$id] = $java ? $heard[$id].$part : (string) $part;
                // Steam: first a number to send back, so that nobody can ask in the name of somebody else.
                if (! $java && str_starts_with($heard[$id], "\xFF\xFF\xFF\xFFA") && strlen($heard[$id]) >= 9 && $told[$id] === true) {
                    $told[$id] = 'twice';
                    @fwrite($lines[$id], self::ask(substr($heard[$id], 5, 4)));

                    continue;
                }
                $count = $java ? self::java($heard[$id]) : self::steam($heard[$id]);
                if ($count !== null && $count >= 0) {
                    $found[$id] = $count;
                }
                if ($count !== null || $part === false || $part === '' || strlen($heard[$id]) > self::LONGEST || ! $java) {
                    fclose($lines[$id]);
                    unset($lines[$id]);
                }
            }
        }
        array_map(fclose(...), $lines);

        return $found;
    }

    private static function hello(string $host, int $port): string
    {
        $hello = "\0".self::number(767).self::number(strlen($host)).$host.pack('n', $port)."\1";

        return self::number(strlen($hello)).$hello."\1\0";
    }

    private static function ask(string $back = ''): string
    {
        return "\xFF\xFF\xFF\xFFTSource Engine Query\0".$back;
    }

    /** null: not all of it is here yet; -1: no number in it */
    public static function java(string $heard): ?int
    {
        $at = 0;
        $length = self::next($heard, $at);
        if ($length === null || $length > 0 && $length <= self::LONGEST && strlen($heard) < $at + $length) {
            return null;
        }
        if ($length < 3 || $length > self::LONGEST || self::next($heard, $at) !== 0) {
            return -1;
        }
        $size = (int) self::next($heard, $at);
        $count = json_decode(substr($heard, $at, max(0, $size)), true, 64)['players']['online'] ?? null;

        return self::sane($count);
    }

    public static function steam(string $heard): int
    {
        if (! str_starts_with($heard, "\xFF\xFF\xFF\xFFI")) {
            return -1;
        }
        // The version of the protocol, four texts that end with a zero, two bytes for the game, then the people.
        $parts = explode("\0", substr($heard, 6), 5);

        return isset($parts[4][2]) ? ord($parts[4][2]) : -1;
    }

    private static function sane(mixed $count): int
    {
        return is_int($count) && $count >= 0 && $count <= 60_000 ? $count : -1;
    }

    private static function number(int $value): string
    {
        $out = '';
        do {
            $low = $value & 127;
            $value >>= 7;
            $out .= chr($low | ($value > 0 ? 128 : 0));
        } while ($value > 0);

        return $out;
    }

    private static function next(string $from, int &$at): ?int
    {
        $value = $shift = 0;
        do {
            if (! isset($from[$at])) {
                return null;
            }
            $byte = ord($from[$at++]);
            $value |= ($byte & 127) << $shift;
            $shift += 7;
        } while ($byte > 127 && $shift < 35);

        return $value;
    }
}
