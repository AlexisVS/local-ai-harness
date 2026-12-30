<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

use LocalAiHarness\Context\LongText;
use LocalAiHarness\Sandbox\BubblewrapSandbox;
use LocalAiHarness\Sandbox\SandboxFailed;

final readonly class RunShell implements Tool
{
    public function __construct(
        private BubblewrapSandbox $sandbox,
        private LongText $longText = new LongText(),
    ) {}

    #[\Override]
    public function name(): string
    {
        return 'run_command';
    }

    #[\Override]
    public function description(): string
    {
        return (
            'Run a shell command in the project folder, to test, to search or to call existing code. '
            . 'Each command starts from scratch, so load the file first: '
            . 'php -r \'require "path/file.php"; echo name(1, 2);\' '
            . 'It works on a temporary copy: '
            . 'to create, change or delete a file, use the other tools.'
        );
    }

    #[\Override]
    public function parameters(): array
    {
        return ['command' => 'Shell command'];
    }

    #[\Override]
    public function prepare(array $arguments): Action
    {
        $command = $arguments['command'];
        if (trim($command) === '' || str_contains($command, "\0")) {
            throw new ToolFailed('The command is empty or invalid.');
        }

        return new Action(fn(): string => $this->run($command), 'Run this command on a throwaway copy of the project?');
    }

    private function run(string $command): string
    {
        try {
            $result = $this->sandbox->run($command);
        } catch (SandboxFailed $error) {
            throw new ToolFailed("The sandbox does not work, so the command was not run: {$error->getMessage()}");
        }

        $status = $result->timedOut
            ? "The command was stopped after {$this->sandbox->timeout} second(s)."
            : "Exit code: {$result->exitCode} (temporary copy: the real files did not change)";

        if ($result->changes !== []) {
            $status .=
                "\nNot kept: " . implode(', ', $result->changes) . '. To really do it, use write_file or delete_file.';
        }

        return (
            $status
            . "\n"
            . ($result->output === '' ? '[no output]' : $this->longText->shorten($result->output, $command))
        );
    }
}
