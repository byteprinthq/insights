<?php

// A pretended node for the tests: php -S 127.0.0.1:<port> node.php. Answers with what lies in the file INSIGHTS_SAYS and writes down each question.
$path = strtok($_SERVER['REQUEST_URI'], '?');
$says = getenv('INSIGHTS_SAYS');
file_put_contents("$says.asked", $path."\n", FILE_APPEND | LOCK_EX);
header('Content-Type: application/json');
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') === '') {
    http_response_code(401);
} elseif ($path === '/api/system') {
    echo '{"version":"1.13.6","system":{"cpu_threads":16,"memory_bytes":68719476736}}';
} elseif (preg_match('#^/api/servers/([^/]+)/logs$#', $path, $found) === 1) {
    echo is_file("$says.$found[1]") ? file_get_contents("$says.$found[1]") : '{"data":["a line that says nothing"]}';
} elseif (preg_match('#^/api/servers/([^/]+)/commands$#', $path, $found) === 1) {
    // A pretended Minecraft: it understands the commands that stand in <says>.<uuid>.game and answers into its console.
    $game = is_file("$says.$found[1].game") ? json_decode((string) file_get_contents("$says.$found[1].game"), true) : [];
    $console = is_file("$says.$found[1]") ? json_decode((string) file_get_contents("$says.$found[1]"), true)['data'] : [];
    foreach (json_decode((string) file_get_contents('php://input'), true)['commands'] ?? [] as $command) {
        file_put_contents("$says.commands", "$found[1] $command\n", FILE_APPEND | LOCK_EX);
        foreach ($game[$command] ?? ['Unknown or incomplete command. See below for error', "$command<--[HERE]"] as $line) {
            $console[] = '['.date('H:i:s').substr((string) microtime(true), -4).' INFO]: '.$line;
        }
    }
    file_put_contents("$says.$found[1]", json_encode(['data' => array_slice($console, -100)]));
    http_response_code(204);
} elseif ($path === '/api/servers') {
    $all = (string) file_get_contents($says);
    if ($all === 'broken') {
        http_response_code(500);
    }
    echo $all;
}
