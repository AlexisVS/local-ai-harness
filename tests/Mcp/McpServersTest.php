<?php

declare(strict_types=1);

use LocalAiHarness\Context\LongText;
use LocalAiHarness\Engine\ToolCall;
use LocalAiHarness\Mcp\McpFailed;
use LocalAiHarness\Mcp\McpServer;
use LocalAiHarness\Mcp\McpServers;
use LocalAiHarness\Tool\InvalidToolCall;
use LocalAiHarness\Tool\ToolFailed;
use LocalAiHarness\Tool\ToolRegistry;

/** A server installed with all its tools, as the harness sees it later. */
function installed(string $mode = 'modern', array $options = []): array
{
    $container = mcpContainer($mode);
    $server = McpServer::fromCommand('demo', ['npx', '-y', 'demo'], ...$options);
    $container->prepare($server);
    $connection = $container->connect($server, install: true);
    $server = $server->with($connection->tools(), $connection->legacy);
    $connection->close();

    return [new ToolRegistry(new McpServers([$server], $container)->tools(new LongText())), $server, $container];
}

function callMcp(ToolRegistry $tools, string $name, string $arguments): string
{
    return ($tools->prepare($name, $tools->arguments(new ToolCall('1', $name, $arguments)))->run)();
}

it('uses the tools of a server, with the old and the new protocol', function (string $mode): void {
    [$tools, $server] = installed($mode);

    expect(array_column($server->tools, 'name'))->toBe(['get.sum', 'fail']);
    expect(callMcp($tools, 'mcp__demo__get_sum', '{"a": 45, "b": 55}'))->toContain('{"a":45,"b":55} = 100');
    // The server is still there for a second call.
    expect(callMcp($tools, 'mcp__demo__get_sum', '{"a": 1, "b": 2}'))->toContain('= 3');
})->with(['modern', 'legacy']);

it('repairs a number written as a text, and keeps a text that looks like a number', function (): void {
    [$tools] = installed();

    expect(callMcp($tools, 'mcp__demo__get_sum', '{"a": "45", "b": 55, "note": "12"}'))
        ->toContain('{"a":45,"b":55,"note":"12"} = 100');
});

it('gives the schema of the server to the model', function (): void {
    [$tools] = installed();
    $json = (string) json_encode($tools->definitions());

    expect($json)->toContain('"a":{"type":"number"}')->toContain('"required":["a","b"]')->toContain('Adds two numbers');
    // An empty list instead of an empty object would be refused by the engine.
    expect($json)->not->toContain('"properties":[]');
});

it('refuses wrong arguments', function (string $arguments): void {
    [$tools] = installed();
    callMcp($tools, 'mcp__demo__get_sum', $arguments);
})->with(['{"a": 1}', '{"a": 1, "b": 2, "c": 3}', '[1'])->throws(InvalidToolCall::class);

it('shows every argument before calling', function (): void {
    [$tools] = installed();
    $arguments = $tools->arguments(new ToolCall('1', 'mcp__demo__get_sum', '{"a": 1, "b": 2, "note": "hello"}'));
    $action = $tools->prepare('mcp__demo__get_sum', $arguments);

    expect($action->preview)
        ->toContain('"a": 1')
        ->toContain('"note": "hello"')
        ->and($action->question)
        ->toContain('demo');
});

it('reports the errors of a tool', function (): void {
    [$tools] = installed();
    callMcp($tools, 'mcp__demo__fail', '{}');
})->throws(ToolFailed::class, 'It broke');

it('explains why a server does not start', function (): void {
    installed('crash');
})->throws(McpFailed::class, 'cannot find the package');

it('isolates the server', function (): void {
    [, $server, $container] = installed();
    $line = implode(' ', $container->command($server));

    expect($line)
        ->toContain('--unshare-all')
        ->toContain('--cap-drop ALL')
        ->toContain('/tools/node-26.10.0 /opt')
        ->toContain('/mcp/demo /cache')
        ->toMatch('/-- npx -y demo$/')
        ->not->toContain('--share-net');
    expect(implode(' ', $container->command($server, install: true)))
        ->toContain('public-only')
        ->toContain('--share-net');
});

it('keeps the network and passes the secrets only when asked', function (): void {
    [, $server, $container] = installed(options: ['network' => true, 'variables' => ['DEMO_TOKEN']]);
    $line = implode(' ', $container->command($server));

    expect($line)->toContain('--share-net')->not->toContain('DEMO_TOKEN');
    putenv('DEMO_TOKEN=abc');
    putenv('OTHER_TOKEN=def');
    $environment = $container->environment($server);
    putenv('DEMO_TOKEN');
    putenv('OTHER_TOKEN');
    expect($environment['DEMO_TOKEN'])->toBe('abc')->and($environment['OTHER_TOKEN'])->toBeFalse();
});

it('refuses other programs', function (): void {
    McpServer::fromCommand('demo', ['./server']);
})->throws(McpFailed::class, 'npx or uvx');

it('refuses a name that could be confused', function (string $name): void {
    McpServer::fromCommand($name, ['npx', 'x']);
})->with(['', 'A', 'a__b', '../x', '-x', str_repeat('a', 40)])->throws(McpFailed::class);
