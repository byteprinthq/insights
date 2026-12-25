<?php

// The number of players over real connections to pretended games: Java in pieces, Steam with its number to send back, silence, nonsense and too much.
declare(strict_types=1);

use Insights\Players;

require __DIR__.'/stand.php';
if (! function_exists('pcntl_fork')) {
    exit("game: was not tried, PHP has no pcntl here\n");
}
$json = json_encode(['version' => ['name' => 'x'], 'players' => ['online' => 37, 'max' => 100, 'sample' => [['name' => 'Somebody', 'id' => '1']]]]);
$packet = "\0".chr(strlen($json) & 127 | 128).chr(strlen($json) >> 7).$json;
$packet = chr(strlen($packet) & 127 | 128).chr(strlen($packet) >> 7).$packet;
$tcp = fn (): mixed => stream_socket_server('tcp://127.0.0.1:0');
$udp = fn (): mixed => stream_socket_server('udp://127.0.0.1:0', flags: STREAM_SERVER_BIND);
$games = ['java' => $tcp(), 'silent' => $tcp(), 'nonsense' => $tcp(), 'much' => $tcp(), 'steam' => $udp(), 'mute' => $udp()];
$port = fn (mixed $line): int => (int) substr((string) strrchr(stream_socket_get_name($line, false), ':'), 1);
$child = pcntl_fork();
if ($child === 0) {
    $end = microtime(true) + 8;
    $open = [];
    while (microtime(true) < $end) {
        $read = [...array_values($games)];
        $write = $except = null;
        if (@stream_select($read, $write, $except, 0, 100_000) > 0) {
            foreach ($read as $line) {
                $name = array_search($line, $games, true);
                if ($name === 'steam') {
                    $asked = stream_socket_recvfrom($line, 2000, 0, $from);
                    stream_socket_sendto($line, str_ends_with($asked, 'abcd') ? "\xFF\xFF\xFF\xFFI\x11S\0m\0f\0g\0\x0a\x00\x09\x20\x00dl" : "\xFF\xFF\xFF\xFFAabcd", 0, $from);
                } elseif ($name === 'mute') {
                    stream_socket_recvfrom($line, 2000);
                } else {
                    $open[] = $one = stream_socket_accept($line, 0);
                    if ($name === 'java') {
                        fwrite($one, substr($packet, 0, 5));
                        usleep(150_000);
                        fwrite($one, substr($packet, 5));
                    } elseif ($name === 'nonsense') {
                        fwrite($one, "HTTP/1.1 200 OK\r\n\r\nhello");
                    } elseif ($name === 'much') {
                        stream_set_blocking($one, false);
                        for ($i = 0; $i < 30; $i++) {
                            @fwrite($one, "\xFF\xFF\xFF\x7F".str_repeat("\xFF", 65_000));
                        }
                    }
                }
            }
        }
    }
    posix_kill(getmypid(), SIGKILL);
}
$places = [];
foreach (array_keys($games) as $i => $name) {
    $places[$i] = ['host' => '127.0.0.1', 'port' => $port($games[$name]), 'java' => ! in_array($name, ['steam', 'mute'], true)];
}
$places[50] = ['host' => '127.0.0.1', 'port' => 1, 'java' => true];
$start = microtime(true);
$found = Players::count($places, 2.0);
$took = microtime(true) - $start;
ksort($found);
is('only those that said a number', [0 => 37, 4 => 9], $found);
is("no longer than allowed ($took s)", true, $took < 2.6);
posix_kill($child, SIGKILL);
pcntl_waitpid($child, $status);
done();
