<?php

declare(strict_types=1);

// A tiny MCP server. The first argument says how it behaves.
$mode = $argv[1] ?? 'modern';
$send = static function (array $message): void {
    fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', ...$message]) . "\n");
};
fwrite(STDERR, "starting {$mode}\n");
if ($mode === 'crash') {
    fwrite(STDERR, "cannot find the package\n");
    exit(1);
}
$ready = $mode !== 'legacy';

while (($line = fgets(STDIN)) !== false) {
    $request = json_decode($line, associative: true);
    $id = $request['id'] ?? null;
    $method = $request['method'] ?? '';
    if ($method === 'notifications/initialized') {
        $ready = true;
        continue;
    }
    if ($id === null || $method === '') {
        continue;
    }
    if ($method === 'initialize' && $mode === 'legacy') {
        $send(['id' => $id, 'result' => ['protocolVersion' => $request['params']['protocolVersion']]]);
        continue;
    }
    if (!$ready || $method === 'server/discover' && $mode === 'legacy') {
        $send(['id' => $id, 'error' => ['code' => -32_601, 'message' => 'Method not found']]);
        continue;
    }
    if (
        $mode !== 'legacy'
        && ($request['params']['_meta']['io.modelcontextprotocol/protocolVersion'] ?? null) === null
    ) {
        $send(['id' => $id, 'error' => ['code' => -32_602, 'message' => 'No protocol version']]);
        continue;
    }

    $arguments = $request['params']['arguments'] ?? [];
    $text = static fn(string $text, bool $error = false): array => [
        'content' => [['type' => 'text', 'text' => $text]],
        'isError' => $error,
    ];
    if ($method === 'tools/call') {
        // Things that a client must cope with before the answer.
        fwrite(STDOUT, "not json\n");
        $send(['method' => 'notifications/message', 'params' => []]);
        $send(['id' => 'from-server', 'method' => 'roots/list']);
        fgets(STDIN);
    }
    $send([
        'id' => $id,
        'result' => match ($method) {
            'server/discover' => ['supportedVersions' => ['2026-07-28']],
            'tools/list' => ($request['params']['cursor'] ?? null) !== null
                ? ['tools' => [['name' => 'fail', 'inputSchema' => ['type' => 'object']]]]
                : [
                    'nextCursor' => 'more',
                    'tools' => [[
                        'name' => 'get.sum',
                        'description' => 'Adds two numbers',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'a' => ['type' => 'number'],
                                'b' => ['type' => 'number'],
                                'note' => ['type' => 'string'],
                            ],
                            'required' => ['a', 'b'],
                        ],
                    ]],
                ],
            'tools/call' => $request['params']['name'] === 'get.sum'
                ? $text(json_encode($arguments) . ' = ' . ($arguments['a'] + $arguments['b']))
                : $text('It broke', error: true),
        },
    ]);
}
