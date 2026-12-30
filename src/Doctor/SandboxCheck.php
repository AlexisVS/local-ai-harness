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
                "cannot isolate programs: {$error->getMessage()}.\n" . self::advice(),
            );
        } finally {
            rmdir($folder);
        }

        return new CheckResult('Sandbox', true, 'can isolate programs');
    }

    private static function advice(): string
    {
        // Since Ubuntu 23.10.
        $setting = '/proc/sys/kernel/apparmor_restrict_unprivileged_userns';
        if (is_readable($setting) && trim((string) file_get_contents($setting)) === '1') {
            return <<<'TEXT'
                Ubuntu blocks it. To allow it for the harness only, once:
                  ./harness apparmor | sudo tee /etc/apparmor.d/local-ai-harness
                  sudo apparmor_parser -r /etc/apparmor.d/local-ai-harness
                What it changes: https://github.com/AlexisVS/local-ai-harness/blob/main/docs/11-single-file.md#on-ubuntu
                TEXT;
        }

        return 'This system may block user namespaces, which nothing runs without: see https://github.com/AlexisVS/local-ai-harness/blob/main/docs/11-single-file.md';
    }
}
