<?php

declare(strict_types=1);

use LocalAiHarness\Doctor\BubblewrapCheck;
use LocalAiHarness\Doctor\Check;
use LocalAiHarness\Doctor\EngineCheck;
use LocalAiHarness\Doctor\PodmanCheck;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

it('reports a program that is missing', function (Check $check): void {
    $result = $check->run();

    expect($result->ok)->toBeFalse()->and($result->detail)->toContain('not found');
})->with([
    'podman' => fn() => new PodmanCheck('/does/not/exist'),
    'bubblewrap' => fn() => new BubblewrapCheck('/does/not/exist'),
]);

it('reports a program that fails', function (Check $check): void {
    expect($check->run()->ok)->toBeFalse();
})->with([
    'podman' => fn() => new PodmanCheck('false'),
    'bubblewrap' => fn() => new BubblewrapCheck('false'),
]);

it('reports the engine state', function (MockHttpClient $http, bool $ok, string $detail): void {
    $result = new EngineCheck($http, 'http://127.0.0.1:9931')->run();

    expect($result->ok)->toBe($ok)->and($result->detail)->toContain($detail);
})->with([
    'ready' => [fn() => new MockHttpClient(new MockResponse('{"status":"ok"}')), true, 'ready'],
    'loading' => [fn() => new MockHttpClient(new MockResponse('', ['http_code' => 503])), false, 'loading'],
    'something else' => [fn() => new MockHttpClient(new MockResponse('', ['http_code' => 404])), false, '404'],
    'stopped' => [
        fn() => new MockHttpClient(static fn() => throw new TransportException('refused')),
        false,
        'not running',
    ],
]);

it('asks the health address of the engine', function (): void {
    $response = new MockResponse('{"status":"ok"}');
    new EngineCheck(new MockHttpClient($response), 'http://127.0.0.1:9931')->run();

    expect($response->getRequestUrl())->toBe('http://127.0.0.1:9931/health');
});

it('starts a real sandbox to check bubblewrap', function (): void {
    expect(new BubblewrapCheck()->run()->ok)->toBeTrue();
});
