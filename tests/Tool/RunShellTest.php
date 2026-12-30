<?php

declare(strict_types=1);

use LocalAiHarness\Runtime\Runtime;
use LocalAiHarness\Sandbox\BubblewrapSandbox;
use LocalAiHarness\Tool\RunShell;
use LocalAiHarness\Tool\ToolFailed;

it('returns the exit code and the output', function (): void {
    $tool = new RunShell(new BubblewrapSandbox(tempProject()));

    expect(runTool($tool, ['command' => 'echo hello; exit 2']))
        ->toBe("Exit code: 2 (temporary copy: the real files did not change)\nhello\n");
});

it('says when a command prints nothing', function (): void {
    expect(runTool(new RunShell(new BubblewrapSandbox(tempProject())), ['command' => 'true']))->toContain('no output');
});

it('says when a command took too long', function (): void {
    $tool = new RunShell(new BubblewrapSandbox(tempProject(), timeout: 1));

    expect(runTool($tool, ['command' => 'sleep 5']))->toContain('stopped after 1 second');
});

it('refuses a command that cannot be run', function (string $command): void {
    runTool(new RunShell(new BubblewrapSandbox(tempProject())), ['command' => $command]);
})->with(['empty' => ' ', 'null byte' => "ls\0 -a"])->throws(ToolFailed::class);

it('refuses when the sandbox is missing', function (): void {
    runTool(new RunShell(new BubblewrapSandbox(tempProject(), new Runtime('/does/not/exist'))), ['command' => 'ls']);
})->throws(ToolFailed::class, 'sandbox');

it('tells which changes were not kept', function (): void {
    $tool = new RunShell(new BubblewrapSandbox(tempProject()));
    $result = runTool($tool, ['command' => 'touch new.txt; echo more >> src/add.php; rm notes.txt']);

    expect($result)
        ->toContain('created new.txt')
        ->toContain('changed src/add.php')
        ->toContain('deleted notes.txt')
        ->toContain('write_file');
});
