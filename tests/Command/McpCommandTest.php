<?php

declare(strict_types=1);

use LocalAiHarness\Command\McpCommand;
use LocalAiHarness\Mcp\McpFile;
use Symfony\Component\Console\Tester\CommandTester;

/** @param list<string> $lines what the user types */
function mcp(string $file, array $arguments, array $lines = [], ?string $data = null): CommandTester
{
    $tester = new CommandTester(new McpCommand(new McpFile($file), mcpContainer(data: $data)));
    $tester->setInputs($lines);
    $tester->execute($arguments);

    return $tester;
}

$add = ['action' => 'add', 'name' => 'demo', 'server' => ['npx', '-y', 'demo']];

it('adds a server with the chosen tools', function (string $choice, array $expected) use ($add): void {
    $file = tempFolder() . '/new/mcp.json';
    $tester = mcp($file, $add, ['y', $choice]);

    expect($tester->getStatusCode())->toBe(0)->and($tester->getDisplay())->toContain('Adds two numbers');
    expect(array_column(new McpFile($file)->load()[0]->tools, 'name'))->toBe($expected);
    expect(fileperms($file) & 0o077)->toBe(0);
})->with([
    ['1', ['get.sum']],
    ['fail, get.sum', ['get.sum', 'fail']],
    ['all', ['get.sum', 'fail']],
]);

it('can choose the tools without a question', function () use ($add): void {
    $file = tempFolder() . '/mcp.json';
    mcp($file, [...$add, '--tools' => 'fail'], ['y']);

    expect(array_column(new McpFile($file)->load()[0]->tools, 'name'))->toBe(['fail']);
});

it('adds nothing when something is wrong', function (array $arguments, array $lines) use ($add): void {
    $file = tempFolder() . '/mcp.json';
    $tester = mcp($file, [...$add, ...$arguments], $lines);

    expect($tester->getStatusCode())->toBe(1)->and(new McpFile($file)->load())->toBe([]);
})->with([
    'the user says no' => [[], ['n']],
    'unknown tool' => [['--tools' => 'nope'], ['y']],
    'no tool' => [[], ['y', '']],
    'bad name' => [['name' => 'A b'], ['y', 'all']],
    'no command' => [['server' => []], ['y', 'all']],
    'remote server' => [['server' => ['https://example.com/mcp']], ['y', 'all']],
]);

it('refuses to replace a server silently', function () use ($add): void {
    $file = tempFolder() . '/mcp.json';
    mcp($file, $add, ['y', 'all']);

    expect(mcp($file, $add, ['y', 'all'])->getDisplay())->toContain('already');
});

it('lists and removes', function () use ($add): void {
    $file = tempFolder() . '/mcp.json';
    expect(mcp($file, [])->getDisplay())->toContain('harness mcp add');
    mcp($file, $add, ['y', '1']);
    expect(mcp($file, ['action' => 'list'])->getDisplay())
        ->toContain('demo')
        ->toContain('npx -y demo')
        ->toContain('get.sum');

    $data = tempFolder();
    mkdir("{$data}/mcp/demo/npm", recursive: true);
    mcp($file, ['action' => 'remove', 'name' => 'demo'], data: $data);
    expect(new McpFile($file)->load())->toBe([]);
    expect(is_dir("{$data}/mcp/demo"))->toBeFalse();
    expect(mcp($file, ['action' => 'remove', 'name' => 'demo'])->getStatusCode())->toBe(1);
});

it('shows and removes a server that this version cannot run', function (): void {
    $path = tempFolder() . '/mcp.json';
    file_put_contents($path, '{"demo": {"image": "x", "command": []}}');
    $tester = new CommandTester(new McpCommand(new McpFile($path), mcpContainer()));

    $tester->execute(['action' => 'list']);
    expect($tester->getDisplay())->toContain('demo')->toContain('cannot be used');

    $tester->execute(['action' => 'remove', 'name' => 'demo']);
    expect($tester->getStatusCode())->toBe(0)->and(file_get_contents($path))->toBe("{}\n");
});
