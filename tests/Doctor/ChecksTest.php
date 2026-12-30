<?php

declare(strict_types=1);

use LocalAiHarness\Doctor\EngineCheck;
use LocalAiHarness\Doctor\SandboxCheck;
use LocalAiHarness\Runtime\Runtime;

it('reports programs that are missing', function (): void {
    $runtime = new Runtime('/does/not/exist');

    expect(new SandboxCheck($runtime)->run()->ok)
        ->toBeFalse()
        ->and(new EngineCheck($runtime)->run()->detail)
        ->toContain('missing');
});

it('reports programs that fail', function (): void {
    expect(new SandboxCheck(fakeRuntime('exit 1'))->run()->ok)->toBeFalse();
    $runtime = fakeRuntime('echo "illegal instruction" >&2; exit 1');
    touch("{$runtime->folder}/models/chat.gguf");
    expect(new EngineCheck($runtime)->run()->detail)->toContain('illegal instruction');
});

it('starts the real sandbox and the real engine', function (): void {
    expect(new SandboxCheck()->run()->ok)->toBeTrue()->and(new EngineCheck()->run()->ok)->toBeTrue();
});
