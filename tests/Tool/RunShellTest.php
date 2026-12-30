<?php

declare(strict_types=1);

use LocalAiHarness\Sandbox\BubblewrapSandbox;
use LocalAiHarness\Tool\RunShell;
use LocalAiHarness\Tool\ToolFailed;

it('returns the exit code and the output', function (): void {
    $tool = new RunShell(new BubblewrapSandbox(tempProject()));

    expect($tool->run(['command' => 'echo hello; exit 2']))
        ->toBe("Exit code: 2 (temporary copy: the real files did not change)\nhello\n");
});

it('says when a command prints nothing', function (): void {
    expect(new RunShell(new BubblewrapSandbox(tempProject()))->run(['command' => 'true']))->toContain('no output');
});

it('says when a command took too long', function (): void {
    $tool = new RunShell(new BubblewrapSandbox(tempProject(), timeout: 1));

    expect($tool->run(['command' => 'sleep 5']))->toContain('stopped after 1 second');
});

it('refuses a command that cannot be run', function (string $command): void {
    new RunShell(new BubblewrapSandbox(tempProject()))->run(['command' => $command]);
})->with(['empty' => ' ', 'null byte' => "ls\0 -a"])->throws(ToolFailed::class);

it('refuses when the sandbox is missing', function (): void {
    new RunShell(new BubblewrapSandbox(tempProject(), '/does/not/exist'))->run(['command' => 'ls']);
})->throws(ToolFailed::class, 'sandbox');
