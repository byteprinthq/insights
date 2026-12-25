<?php

// For collect.php: a pretended game that answers Steam's query on one port, with two players. Ends by itself.
$line = stream_socket_server('udp://127.0.0.1:'.(int) $argv[1], $code, $problem, STREAM_SERVER_BIND);
for ($i = 0; $i < 20 && $line !== false; $i++) {
    stream_set_timeout($line, 30);
    $asked = stream_socket_recvfrom($line, 1500, 0, $from);
    if ($asked === false || $from === '') {
        break;
    }
    stream_socket_sendto($line, "\xFF\xFF\xFF\xFFI\x11Name\0map\0folder\0Game\0\x0a\x00\x02\x08\x00", 0, $from);
}
