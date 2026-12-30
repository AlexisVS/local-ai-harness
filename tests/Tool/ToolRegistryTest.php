<?php

declare(strict_types=1);

use LocalAiHarness\Engine\ToolCall;
use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Tool\InvalidToolCall;
use LocalAiHarness\Tool\ReadFile;
use LocalAiHarness\Tool\ToolRegistry;

function registry(): ToolRegistry
{
    return new ToolRegistry([new ReadFile(new PathGuard(tempProject()))]);
}

it('describes the tools to the model', function (): void {
    expect(registry()->definitions())->toBe([[
        'type' => 'function',
        'function' => [
            'name' => 'read_file',
            'description' => 'Read a text file.',
            'parameters' => [
                'type' => 'object',
                'properties' => ['path' => ['type' => 'string', 'description' => 'Relative file path']],
                'required' => ['path'],
            ],
        ],
    ]]);
});

it('returns the arguments of a valid call', function (): void {
    expect(registry()->arguments(new ToolCall('1', 'read_file', '{"path":"notes.txt"}')))->toBe([
        'path' => 'notes.txt',
    ]);
});

it('refuses an invalid call', function (string $name, string $arguments, string $reason): void {
    expect(fn() => registry()->arguments(new ToolCall('1', $name, $arguments)))
        ->toThrow(InvalidToolCall::class, $reason);
})->with([
    'unknown tool' => ['delete_everything', '{}', 'Unknown tool'],
    'broken JSON' => ['read_file', '{"path":', 'JSON object'],
    'not an object' => ['read_file', '"notes.txt"', 'JSON object'],
    'missing argument' => ['read_file', '{}', 'path'],
    'wrong type' => ['read_file', '{"path":["notes.txt"]}', 'path'],
    'extra argument' => ['read_file', '{"path":"notes.txt","force":"yes"}', 'force'],
]);
