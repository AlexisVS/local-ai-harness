<?php

declare(strict_types=1);

use LocalAiHarness\Tool\Tool;
use Symfony\Component\Process\Process;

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
