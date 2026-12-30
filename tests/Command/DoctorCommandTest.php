<?php

declare(strict_types=1);

use LocalAiHarness\Command\DoctorCommand;
use LocalAiHarness\Doctor\Check;
use LocalAiHarness\Doctor\CheckResult;
use Symfony\Component\Console\Tester\CommandTester;

function fakeCheck(string $name, bool $ok, string $detail): Check
{
    return new readonly class($name, $ok, $detail) implements Check {
        public function __construct(
            private string $name,
            private bool $ok,
            private string $detail,
        ) {}

        public function run(): CheckResult
        {
            return new CheckResult($this->name, $this->ok, $this->detail);
        }
    };
}

it('succeeds when everything is ready', function (): void {
    $tester = new CommandTester(new DoctorCommand([fakeCheck('Podman', true, 'version 6')]));

    expect($tester->execute([]))->toBe(0)->and($tester->getDisplay())->toContain('Podman')->toContain('version 6');
});

it('fails when one check fails, and still runs the others', function (): void {
    $tester = new CommandTester(new DoctorCommand([
        fakeCheck('Podman', false, 'not found'),
        fakeCheck('Engine', true, 'ready'),
    ]));

    expect($tester->execute([]))->toBe(1)->and($tester->getDisplay())->toContain('not found')->toContain('ready');
});
