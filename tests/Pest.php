<?php

declare(strict_types=1);

use LocalAiHarness\Mcp\McpContainer;
use LocalAiHarness\Runtime\Runtime;
use LocalAiHarness\Tool\Tool;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\HttpClientInterface;

pest()->afterEach(function (): void {
    new Process(['rm', '-rf', '--', testFolders()])->run();
});

/** Everything the tests create goes here, and is deleted after each test. */
function testFolders(): string
{
    return sys_get_temp_dir() . '/lah-tests-' . getmypid();
}

/** Creates an empty folder for one test. */
function tempFolder(): string
{
    $folder = testFolders() . '/' . bin2hex(random_bytes(8));
    mkdir($folder, 0o700, recursive: true);

    return (string) realpath($folder);
}

/** Creates a project next to a secret file that must stay out of reach. */
function tempProject(): string
{
    $parent = tempFolder();
    mkdir("{$parent}/project/src", recursive: true);
    file_put_contents("{$parent}/secret.txt", 'TOP SECRET');
    file_put_contents("{$parent}/project/notes.txt", 'Meeting on May 12.');
    file_put_contents("{$parent}/project/src/add.php", '<?php // add');

    return "{$parent}/project";
}

/** @param array<string, string> $arguments */
function runTool(Tool $tool, array $arguments): string
{
    return ($tool->prepare($arguments)->run)();
}

/**
 * A web without the Internet: every name leads to the given address.
 *
 * @param list<MockResponse> $responses
 */
function fakeWeb(array $responses, string $address = '93.184.215.14'): HttpClientInterface
{
    return new MockHttpClient($responses)->withOptions(['resolve' => ['example.com' => $address]]);
}

function padded(string $text): string
{
    return $text . ' ' . str_repeat('-', 600);
}

/** Programs of the harness where the sandbox only records its arguments, then runs this script. */
function fakeRuntime(string $body): Runtime
{
    $folder = tempFolder();
    foreach (['bin', 'engine', 'search', 'models'] as $name) {
        mkdir("{$folder}/{$name}");
    }
    file_put_contents("{$folder}/bin/bwrap", "#!/bin/sh\necho \"\$*\" >> '{$folder}/log'\n{$body}\n");
    // Logs its options too, then runs what comes after them.
    file_put_contents(
        "{$folder}/bin/die-with-parent",
        "#!/bin/sh\necho \"\$*\" >> '{$folder}/log'\nwhile [ \"\$1\" != -- ]; do shift; done; shift 2; exec \"\$@\"\n",
    );
    chmod("{$folder}/bin/bwrap", 0o700);
    chmod("{$folder}/bin/die-with-parent", 0o700);

    return new Runtime($folder);
}

/** Starts the fake MCP server instead of a real one, whose program is already there. */
function mcpContainer(string $mode = 'modern', ?string $data = null): McpContainer
{
    $data ??= tempFolder();
    foreach (['node-26.10.0', 'uv-0.14.0'] as $tool) {
        is_dir("{$data}/tools/{$tool}") || mkdir("{$data}/tools/{$tool}", recursive: true);
    }
    $php = PHP_BINARY === '' ? 'php' : PHP_BINARY;
    $php = is_file(dirname(__DIR__) . '/.build/runtime/bin/php') ? dirname(__DIR__) . '/.build/runtime/bin/php' : $php;

    return new McpContainer($data, fakeRuntime("exec '{$php}' '" . __DIR__ . "/fake-mcp-server.php' {$mode}"));
}
