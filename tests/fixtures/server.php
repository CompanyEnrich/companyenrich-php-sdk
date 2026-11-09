<?php

declare(strict_types=1);

// A raw TCP server for RealServerTest. The first path segment selects the scenario.
// Usage: php server.php <log-file>. Prints the port, then serves until terminated.

$log = $argv[1];
$server = stream_socket_server('tcp://127.0.0.1:0');
$name = (string) stream_socket_get_name($server, false);
echo substr($name, (int) strrpos($name, ':') + 1), "\n";

function respond($socket, int $status, string $body, int $declaredLength = -1): void
{
    $length = $declaredLength >= 0 ? $declaredLength : strlen($body);
    fwrite($socket, "HTTP/1.1 {$status} X\r\nContent-Length: {$length}\r\nConnection: close\r\n\r\n{$body}");
}

$requests = 0;
while (true) {
    $socket = @stream_socket_accept($server, 60);
    if ($socket === false) {
        continue;
    }

    $line = trim((string) fgets($socket));
    $headers = [];
    while (($header = fgets($socket)) !== false && $header !== "\r\n") {
        [$key, $value] = explode(':', $header, 2);
        $headers[strtolower($key)] = trim($value);
    }
    $length = (int) ($headers['content-length'] ?? 0);
    $body = $length > 0 ? (string) fread($socket, $length) : '';
    file_put_contents($log, json_encode(['line' => $line, 'headers' => $headers, 'body' => $body]) . "\n", FILE_APPEND);

    $requests++;
    $target = explode(' ', $line)[1] ?? '/';
    $scenario = explode('/', $target)[1] ?? '';

    switch ($scenario) {
        case 'ok':
            respond($socket, 200, '{"items":[],"userId":"u"}');
            break;
        case 'truncated':
            respond($socket, 200, '{"items":', 1000);
            break;
        case 'drop':
            break;
        case 'flaky':
            $requests % 2 === 1 ? respond($socket, 503, '{}') : respond($socket, 200, '{"userId":"u"}');
            break;
        case 'stall':
            sleep(4);
            break;
        case 'stream':
            $payload = "{\"domain\":\"café.com\"}\n{\"domain\":\"b.com\"}\n";
            $split = (int) strpos($payload, "\xC3") + 1;
            respond($socket, 200, substr($payload, 0, $split), strlen($payload));
            fflush($socket);
            usleep(30000);
            fwrite($socket, substr($payload, $split));
            break;
        case 'stream-drop':
            respond($socket, 200, "{\"index\":0}\n", 1000);
            fflush($socket);
            usleep(30000);
            break;
        case 'stream-stall':
            respond($socket, 200, "{\"index\":0}\n", 1000);
            fflush($socket);
            sleep(4);
            break;
        case 'stream-long':
            $line = "{\"index\":0}\n";
            respond($socket, 200, $line, strlen($line) * 2000);
            fflush($socket);
            for ($i = 1; $i < 2000; $i++) {
                if (@fwrite($socket, $line) === false) {
                    break;
                }
                usleep(500);
            }
            break;
        default:
            respond($socket, 404, '{}');
    }

    fclose($socket);
}
