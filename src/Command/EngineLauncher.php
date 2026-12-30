<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\EngineRunner;
use LocalAiHarness\Ui\TerminalUi;

/** Makes sure that the engines run while they are needed, and not longer. */
final class EngineLauncher
{
    /** @var list<EngineRunner> */
    private readonly array $runners;

    /** @var list<EngineRunner> */
    private array $started = [];

    public function __construct(EngineRunner ...$runners)
    {
        $this->runners = array_values($runners);
    }

    /** @throws EngineFailed */
    public function start(TerminalUi $ui): void
    {
        $stopped = array_values(array_filter(
            $this->runners,
            static fn(EngineRunner $runner): bool => !$runner->isReady(),
        ));
        if ($stopped === []) {
            return;
        }

        // Closing the terminal or pressing Ctrl+C must not leave the engines running.
        register_shutdown_function($this->stop(...));
        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
            pcntl_signal($signal, static fn(): never => exit(128 + $signal), restart_syscalls: false);
        }

        foreach ($stopped as $runner) {
            $this->started[] = $runner;
            $ui->status('Starting the engine...');
            $runner->start();
        }
        $ui->clearStatus();
    }

    /** Stops only the engines that were started here. */
    public function stop(): void
    {
        $started = $this->started;
        $this->started = [];
        foreach ($started as $runner) {
            $runner->stop();
        }
    }
}
