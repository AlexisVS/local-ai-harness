<?php

declare(strict_types=1);

namespace LocalAiHarness\Command;

use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\EngineRunner;
use LocalAiHarness\Ui\TerminalUi;
use Symfony\Component\Console\Input\InputInterface;

/** Makes sure that the engine runs while it is needed, and not longer. */
final class EngineLauncher
{
    private bool $started = false;

    public function __construct(
        private readonly EngineRunner $runner,
    ) {}

    /** @throws EngineFailed */
    public function start(InputInterface $input, TerminalUi $ui): void
    {
        if ($this->runner->isReady()) {
            return;
        }

        if (
            !$this->runner->isDownloaded()
            && !$ui->confirm($input, 'First start: download the engine and the model (about 2.2 GB)?')
        ) {
            throw new EngineFailed('The engine is needed to continue.');
        }

        // Closing the terminal or pressing Ctrl+C must not leave the engine running.
        $this->started = true;
        register_shutdown_function($this->stop(...));
        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
            pcntl_signal($signal, static fn(): never => exit(128 + $signal), restart_syscalls: false);
        }

        $ui->status('Starting the engine...');
        $this->runner->start($ui->status(...));
        $ui->clearStatus();
    }

    /** Stops the engine only if it was started here. */
    public function stop(): void
    {
        if ($this->started) {
            $this->started = false;
            $this->runner->stop();
        }
    }
}
