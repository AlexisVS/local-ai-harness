<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\EngineRunner;
use LocalAiHarness\Ui\TerminalUi;
use Symfony\Component\Console\Input\InputInterface;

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
    public function start(InputInterface $input, TerminalUi $ui): void
    {
        $stopped = array_values(array_filter(
            $this->runners,
            static fn(EngineRunner $runner): bool => !$runner->isReady(),
        ));
        if ($stopped === []) {
            return;
        }

        $missing = array_map(
            static fn(EngineRunner $runner): string => $runner->description(),
            array_filter($stopped, static fn(EngineRunner $runner): bool => !$runner->isDownloaded()),
        );
        if ($missing !== [] && !$ui->confirm($input, 'First start: download ' . implode(' and ', $missing) . '?')) {
            throw new EngineFailed(
                'Nothing was downloaded. To need less, set contextMode or webSearch to false in config.json.',
            );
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
            $runner->start($ui->status(...));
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
