<?php

declare(strict_types=1);

use LocalAiHarness\Mcp\McpContainer;
use LocalAiHarness\Mcp\McpFailed;
use LocalAiHarness\Mcp\McpServer;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

it('refuses a program that is not the expected one', function (): void {
    $data = tempFolder();
    $container = new McpContainer($data, fakeRuntime(''), new MockHttpClient(new MockResponse('something else')));

    expect(fn() => $container->prepare(McpServer::fromCommand('demo', ['npx', 'x'])))
        ->toThrow(McpFailed::class, 'not the expected file');
    expect(glob("{$data}/tools/*"))->toBe([]);
});

it('asks to add again a server whose files are missing', function (): void {
    new McpContainer(tempFolder(), fakeRuntime(''))->command(McpServer::fromCommand('demo', ['npx', 'x']));
})->throws(McpFailed::class, 'mcp remove demo');
