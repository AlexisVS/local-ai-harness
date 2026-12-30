<?php

declare(strict_types=1);

namespace LocalAiHarness\Doctor;

use LocalAiHarness\Sandbox\BubblewrapSandbox;
use LocalAiHarness\Sandbox\SandboxFailed;

/** Starts a real sandbox: bubblewrap can be installed and still be blocked by the system. */
final readonly class BubblewrapCheck implements Check
{
    public function __construct(
        private string $program = 'bwrap',
    ) {}

    #[\Override]
    public function run(): CheckResult
    {
        $folder = sys_get_temp_dir() . '/lah-doctor-' . bin2hex(random_bytes(8));
        mkdir($folder, 0o700);

        try {
            new BubblewrapSandbox($folder, $this->program)->run('true');
        } catch (SandboxFailed $error) {
            return new CheckResult('Bubblewrap', false, "cannot isolate commands: {$error->getMessage()}");
        } finally {
            rmdir($folder);
        }

        return new CheckResult('Bubblewrap', true, 'can isolate commands');
    }
}
