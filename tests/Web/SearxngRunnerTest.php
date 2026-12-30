<?php

declare(strict_types=1);

use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\Podman;
use LocalAiHarness\Web\SearxngRunner;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** @param list<int> $statuses */
function searxng(array $statuses, string $program): SearxngRunner
{
    $responses = array_map(
        static fn(int $status): MockResponse => new MockResponse('', [
            'http_code' => $status,
        ]),
        $statuses,
    );

    return new SearxngRunner(new MockHttpClient($responses), 'http://127.0.0.1:9933', new Podman($program));
}

it('starts a pinned version that only this machine can reach', function (): void {
    [$program, $log] = fakePodman('case "$1" in inspect) echo true;; esac');
    searxng([503, 200], $program)->start(static fn(string $message): null => null);

    expect((string) file_get_contents($log))
        ->toContain('-p 127.0.0.1:9933:8080')
        ->toContain('--name lah-search')
        ->toMatch('/@sha256:[0-9a-f]{64}/')
        ->not->toContain('secret_key');
});

it('explains why the search did not start', function (): void {
    [$program] = fakePodman('case "$1" in inspect) echo false;; logs) echo "bad settings" >&2;; esac');
    searxng([503], $program)->start(static fn(string $message): null => null);
})->throws(EngineFailed::class, 'bad settings');

it('knows whether it is already there', function (int $code, bool $expected): void {
    [$program] = fakePodman("exit {$code}");

    expect(searxng([], $program)->isDownloaded())->toBe($expected);
})->with([[0, true], [1, false]]);

it('removes its container when it stops', function (): void {
    [$program, $log] = fakePodman();
    searxng([], $program)->stop();

    expect((string) file_get_contents($log))->toContain('rm -f')->toContain('lah-search');
});
