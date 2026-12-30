<?php

declare(strict_types=1);

namespace LocalAiHarness\Doctor;

use LocalAiHarness\Runtime\Runtime;
use LocalAiHarness\Sandbox\BubblewrapSandbox;
use LocalAiHarness\Sandbox\SandboxFailed;

/** Starts a real sandbox: some systems do not let programs create one. */
final readonly class SandboxCheck implements Check
{
    public function __construct(
        private Runtime $runtime = new Runtime(),
    ) {}

    #[\Override]
    public function run(): CheckResult
    {
        $folder = sys_get_temp_dir() . '/lah-doctor-' . bin2hex(random_bytes(8));
        mkdir($folder, 0o700);

        try {
            new BubblewrapSandbox($folder, $this->runtime)->run('true');
        } catch (SandboxFailed $error) {
            return new CheckResult(
                'Sandbox',
                false,
                "cannot isolate programs: {$error->getMessage()}. "
                . 'This system may block user namespaces, which nothing runs without: see docs/11-single-file.md',
            );
        } finally {
            rmdir($folder);
        }

        return new CheckResult('Sandbox', true, 'can isolate programs');
    }
}
