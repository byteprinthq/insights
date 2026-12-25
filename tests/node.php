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
} elseif ($path === '/api/servers') {
    $all = (string) file_get_contents($says);
    if ($all === 'broken') {
        http_response_code(500);
    }
    echo $all;
}
