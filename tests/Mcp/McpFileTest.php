<?php

declare(strict_types=1);

use LocalAiHarness\Mcp\McpFile;

it('keeps working with a server that this version cannot run', function (): void {
    $path = tempFolder() . '/mcp.json';
    // Written by version 0.2.0, after: mcp add demo --image docker.io/someone/demo
    file_put_contents($path, json_encode([
        'demo' => ['image' => 'docker.io/someone/demo', 'command' => [], 'tools' => []],
        'time' => ['image' => 'docker.io/x', 'command' => ['uvx', 'mcp-server-time'], 'tools' => []],
    ]));
    $file = new McpFile($path);

    expect(array_column($file->load(), 'name'))
        ->toBe(['time'])
        ->and($file->unusable())
        ->toBe(['demo' => 'Give a command that starts with npx or uvx.']);
});

it('keeps the server it cannot run until the user removes it', function (): void {
    $path = tempFolder() . '/mcp.json';
    file_put_contents($path, '{"demo": {"image": "x", "command": []}}');
    $file = new McpFile($path);

    $file->save($file->load());
    expect(array_keys($file->unusable()))->toBe(['demo']);

    $file->forget('demo');
    expect($file->unusable())->toBe([]);
});
