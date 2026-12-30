<?php

declare(strict_types=1);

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

/**
 * A script that replaces podman: it writes its arguments and the key it receives in a file.
 *
 * @return array{string, string} the program and the file
 */
function fakePodman(string $body = ''): array
{
    $folder = tempFolder();
    $log = "{$folder}/log";
    file_put_contents("{$folder}/podman", "#!/bin/sh\necho \"\$* key=\$LLAMA_API_KEY\" >> '{$log}'\n{$body}\n");
    chmod("{$folder}/podman", 0o700);

    return ["{$folder}/podman", $log];
}

function padded(string $text): string
{
    return $text . ' ' . str_repeat('-', 600);
}

/** A podman that starts the fake MCP server instead of a container. */
function mcpPodman(string $mode = 'modern'): string
{
    $program = tempFolder() . '/podman';
    $server = __DIR__ . '/fake-mcp-server.php';
    file_put_contents(
        $program,
        "#!/bin/sh\necho \"\$*\" >> \"\$0.log\"\n[ \"\$1\" = run ] || exit 0\nexec php '{$server}' {$mode}\n",
    );
    chmod($program, 0o700);

    return $program;
}
