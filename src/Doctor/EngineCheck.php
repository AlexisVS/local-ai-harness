<?php

declare(strict_types=1);

namespace LocalAiHarness\Doctor;

use LocalAiHarness\Runtime\Container;
use LocalAiHarness\Runtime\Runtime;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/** Starts the engine without a model, to know whether it works on this machine. */
final readonly class EngineCheck implements Check
{
    public function __construct(
        private Runtime $runtime = new Runtime(),
    ) {}

    #[\Override]
    public function run(): CheckResult
    {
        if (!is_file("{$this->runtime->folder}/models/chat.gguf")) {
            return new CheckResult('Engine', false, "the model is missing in {$this->runtime->folder}");
        }

        try {
            $process = new Process(
                new Container($this->runtime)->command('engine', [], ['/app/llama-server', '--version']),
                env: Container::environment(['LD_LIBRARY_PATH' => '/app']),
                timeout: 20,
            );
            $process->run();
        } catch (ExceptionInterface $error) {
            return new CheckResult('Engine', false, $error->getMessage());
        }

        return $process->isSuccessful()
            ? new CheckResult('Engine', true, 'can start on this machine')
            : new CheckResult('Engine', false, 'does not work: ' . trim($process->getErrorOutput()));
    }
}
