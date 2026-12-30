<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

use LocalAiHarness\Sandbox\BubblewrapSandbox;
use LocalAiHarness\Sandbox\SandboxFailed;

final readonly class RunShell implements Tool
{
    public function __construct(
        private BubblewrapSandbox $sandbox,
    ) {}

    #[\Override]
    public function name(): string
    {
        return 'run_command';
    }

    #[\Override]
    public function description(): string
    {
        return 'Run a shell command on a temporary copy of the project. It cannot change the real files.';
    }

    #[\Override]
    public function parameters(): array
    {
        return ['command' => 'Shell command'];
    }

    #[\Override]
    public function run(array $arguments): string
    {
        $command = $arguments['command'];
        if (trim($command) === '' || str_contains($command, "\0")) {
            throw new ToolFailed('The command is empty or invalid.');
        }

        try {
            $result = $this->sandbox->run($command);
        } catch (SandboxFailed $error) {
            throw new ToolFailed("The sandbox does not work, so the command was not run: {$error->getMessage()}");
        }

        $status = $result->timedOut
            ? "The command was stopped after {$this->sandbox->timeout} second(s)."
            : "Exit code: {$result->exitCode} (temporary copy: the real files did not change)";

        return $status . "\n" . ($result->output === '' ? '[no output]' : $result->output);
    }
}
