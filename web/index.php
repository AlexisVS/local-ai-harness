<?php

/*
 * The only PHP file that the browser can call. It knows nothing about the model nor the project: it checks who is
 * asking, then gives the message to the harness, which runs in the terminal.
 */

declare(strict_types=1);

$origin = getenv('HARNESS_ORIGIN');
$token = (string) getenv('HARNESS_TOKEN');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? '';

$stop = static function (int $status, string $text): never {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit($text . "\n");
};
$isToken = static fn(mixed $value): bool => $token !== '' && is_string($value) && hash_equals($token, $value);

// The secret address of the terminal is exchanged for cookies that scripts and other sites cannot use.
if ($method === 'GET' && $path === '/' && $isToken($_GET['token'] ?? null)) {
    $cookie = ['path' => '/', 'httponly' => true, 'samesite' => 'Strict'];
    setcookie('harness', $token, $cookie);
    setcookie('harness_steps', (string) getenv('HARNESS_READER'), $cookie);
    header('Location: /', response_code: 303);
    exit();
}

if (!$isToken($_COOKIE['harness'] ?? null)) {
    $stop(403, 'Open the address that the harness shows in the terminal.');
}

if ($method === 'GET' && $path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/page.html');
    exit();
}

if ($method !== 'POST' || $path !== '/message') {
    $stop(404, 'Not found.');
}

// A browser always says which site sends a message.
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin) {
    $stop(403, 'This message comes from another site.');
}

$message = json_decode((string) file_get_contents('php://input', length: 100_000), associative: true);
$type = is_array($message) ? $message['type'] ?? null : null;
$text = is_array($message) && is_string($message['text'] ?? null) ? trim($message['text']) : '';
$id = is_array($message) && is_string($message['id'] ?? null) ? $message['id'] : '';
$clean = match (true) {
    $type === 'request' && $text !== '' => ['type' => 'request', 'text' => $text],
    $type === 'decision' && $id !== '' && is_bool($message['allowed'] ?? null) => [
        'type' => 'decision',
        'id' => $id,
        'allowed' => $message['allowed'],
    ],
    $type === 'forget' => ['type' => 'forget'],
    default => $stop(400, 'This is not a message for the harness.'),
};

$harness = stream_socket_client('unix:///session/inbox.sock', timeout: 2);
if ($harness === false) {
    $stop(503, 'The harness does not answer.');
}
fwrite($harness, json_encode($clean, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
fclose($harness);
http_response_code(202);
