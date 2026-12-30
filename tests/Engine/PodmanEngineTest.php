<?php

declare(strict_types=1);

use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\PodmanEngine;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A script that replaces podman: it writes its arguments and the key it receives in a file.
 *
 * @return array{string, string} the program and the file
 */
function fakePodman(string $body = ''): array
{
    $folder = tempFolder();
    $log = "{$folder}/log";
    file_put_contents("{$folder}/podman", "#!/bin/sh\necho \"\$* key=\$LLAMA_API_KEY\" >> '{$log}'\n{$body}\n");
    chmod("{$folder}/podman", 0o700);

    return ["{$folder}/podman", $log];
}

/** @param list<int> $statuses answers of the health address, one after the other */
function podmanEngine(array $statuses, string $program): PodmanEngine
{
    $responses = array_map(
        static fn(int $status): MockResponse => new MockResponse('', [
            'http_code' => $status,
        ]),
        $statuses,
    );

    return new PodmanEngine(new MockHttpClient($responses), 'http://127.0.0.1:9931', 'the-key', $program);
}

it('starts the container and waits for the model', function (): void {
    [$program, $log] = fakePodman('case "$1" in inspect) echo true;; volume) exit 1;; esac');
    podmanEngine([503, 503, 200], $program)->start(static fn(string $message): null => null);
    $calls = (string) file_get_contents($log);

    expect($calls)
        ->toContain('run -d --replace')
        ->toContain('-p 127.0.0.1:9931:8080')
        ->toContain('key=the-key')
        ->toMatch('/@sha256:[0-9a-f]{64}/')
        ->not->toContain('LLAMA_API_KEY=the-key');
});

it('explains why the engine did not start', function (string $body, string $reason): void {
    [$program] = fakePodman($body);

    expect(fn() => podmanEngine([503], $program)->start(static fn(string $message): null => null))
        ->toThrow(EngineFailed::class, $reason);
})->with([
    'podman refuses' => ['case "$1" in run) echo "port is busy" >&2; exit 125;; esac', 'port is busy'],
    'engine crashes' => ['case "$1" in inspect) echo false;; logs) echo "bad model" >&2;; esac', 'bad model'],
]);

it('explains that podman is missing', function (): void {
    podmanEngine([503], '/does/not/exist')->start(static fn(string $message): null => null);
})->throws(EngineFailed::class, 'Podman');

it('knows whether the engine is ready', function (int $status, bool $ready): void {
    expect(podmanEngine([$status], 'false')->isReady())->toBe($ready);
})->with([[200, true], [503, false]]);

it('knows whether the model is already there', function (): void {
    $volume = tempFolder();
    [$program] = fakePodman("case \"\$1\" in volume) echo '{$volume}';; esac");
    $engine = podmanEngine([], $program);
    $before = $engine->isDownloaded();

    $folder = "{$volume}/models--unsloth--Qwen3.5-2B-GGUF/snapshots/abc";
    mkdir($folder, recursive: true);
    touch("{$folder}/Qwen3.5-2B-Q4_K_M.gguf");

    expect($before)->toBeFalse()->and($engine->isDownloaded())->toBeTrue();
});

it('removes the container when it stops', function (): void {
    [$program, $log] = fakePodman();
    podmanEngine([], $program)->stop();

    expect((string) file_get_contents($log))->toContain('rm -f');
});
