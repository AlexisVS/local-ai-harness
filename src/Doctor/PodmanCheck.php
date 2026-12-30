<?php

declare(strict_types=1);

namespace LocalAiHarness\Doctor;

use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

final readonly class PodmanCheck implements Check
{
    /** Exit code of the shell when a program does not exist. */
    private const int NOT_FOUND = 127;

    public function __construct(
        private string $program = 'podman',
    ) {}

    public function run(): CheckResult
    {
        try {
            $process = new Process([$this->program, '--version'], timeout: 10);
            $process->run();
        } catch (ExceptionInterface $error) {
            return new CheckResult('Podman', false, $error->getMessage());
        }

        if ($process->getExitCode() === self::NOT_FOUND) {
            return new CheckResult('Podman', false, 'not found');
        }

        return $process->isSuccessful()
            ? new CheckResult('Podman', true, trim($process->getOutput()))
            : new CheckResult('Podman', false, 'does not work: ' . trim($process->getErrorOutput()));
    }
}
