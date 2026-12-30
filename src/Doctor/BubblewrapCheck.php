<?php

declare(strict_types=1);

namespace LocalAiHarness\Doctor;

use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/** Starts a real sandbox: bubblewrap can be installed and still be blocked by the system. */
final readonly class BubblewrapCheck implements Check
{
    /** Exit code of the shell when a program does not exist. */
    private const int NOT_FOUND = 127;

    public function __construct(
        private string $program = 'bwrap',
    ) {}

    public function run(): CheckResult
    {
        try {
            $process = new Process([
                $this->program,
                '--unshare-user',
                '--unshare-all',
                '--ro-bind',
                '/',
                '/',
                'true',
            ], timeout: 10);
            $process->run();
        } catch (ExceptionInterface $error) {
            return new CheckResult('Bubblewrap', false, $error->getMessage());
        }

        if ($process->getExitCode() === self::NOT_FOUND) {
            return new CheckResult('Bubblewrap', false, 'not found');
        }

        return $process->isSuccessful()
            ? new CheckResult('Bubblewrap', true, 'can isolate commands')
            : new CheckResult('Bubblewrap', false, 'cannot isolate commands: ' . trim($process->getErrorOutput()));
    }
}
