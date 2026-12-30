<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Agent\Agent;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Policy\Policy;
use LocalAiHarness\Sandbox\BubblewrapSandbox;
use LocalAiHarness\Tool\ReadFile;
use LocalAiHarness\Tool\RunShell;
use LocalAiHarness\Tool\ToolRegistry;
use LocalAiHarness\Ui\TerminalUi;
use Symfony\Component\Console\Input\InputInterface;

/** Puts the pieces together for one project. */
final readonly class AgentFactory
{
    public function __construct(
        private Engine $engine,
        private string $home,
    ) {}

    /** @throws \InvalidArgumentException when the folder cannot be used */
    public function create(string $folder, InputInterface $input, TerminalUi $ui): Agent
    {
        $guard = new PathGuard($folder);

        // The model can read the whole project: a home folder holds SSH keys, mail, passwords...
        if (str_starts_with(rtrim($this->home, '/') . '/', rtrim($guard->project, '/') . '/')) {
            throw new \InvalidArgumentException("This folder is too broad, open a project instead: {$guard->project}");
        }

        return new Agent(
            $this->engine,
            new ToolRegistry([new ReadFile($guard), new RunShell(new BubblewrapSandbox($guard->project))]),
            new Policy(),
            static fn(): bool => $ui->confirm($input, 'Run this command on a throwaway copy of the project?'),
            $ui->show(...),
        );
    }
}
