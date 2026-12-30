<?php

declare(strict_types=1);

use LocalAiHarness\Command\AppArmorCommand;
use LocalAiHarness\Runtime\Runtime;
use Symfony\Component\Console\Tester\CommandTester;

it('allows only the programs of the harness', function (): void {
    $tester = new CommandTester(new AppArmorCommand(new Runtime('/home/me/data/runtime/0.4.0-abc')));
    $tester->execute([]);

    // Any version, so that an update does not need the administrator again.
    expect($tester->getDisplay())
        ->toContain('"/home/me/data/runtime/*/bin/{bwrap,pasta,pasta.avx2}"')
        ->toContain('userns,');
});

it('refuses a folder that would change the meaning of the rule', function (string $folder): void {
    $tester = new CommandTester(new AppArmorCommand(new Runtime($folder)));
    $tester->execute([]);

    expect($tester->getStatusCode())->toBe(1)->and($tester->getDisplay())->not->toContain('userns');
})->with(['/home/**/x/y', '/home/a"b/x', '/home/{a,b}/x', "/home/a\nb/x", '/home/@{x}/y']);
