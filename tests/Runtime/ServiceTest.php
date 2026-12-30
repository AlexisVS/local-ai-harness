<?php

declare(strict_types=1);

use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\LlamaServer;
use LocalAiHarness\Engine\LocalModel;
use LocalAiHarness\Runtime\Container;
use LocalAiHarness\Runtime\Runtime;
use LocalAiHarness\Runtime\Service;
use LocalAiHarness\Web\SearxngRunner;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** @return array{Service, string} a service that runs a shell script instead of the real program, and its log */
function fakeService(string $body): array
{
    $runtime = fakeRuntime($body);

    return [new Service(new Container($runtime), 'test', tempFolder()), "{$runtime->folder}/log"];
}

function answers(int ...$statuses): MockHttpClient
{
    return new MockHttpClient(array_map(
        static fn(int $status): MockResponse => new MockResponse('', ['http_code' => $status]),
        $statuses,
    ));
}

it('explains why the engine did not start', function (): void {
    [$service, $log] = fakeService('echo "bad model" >&2; exit 1');
    expect(fn() => new LlamaServer(answers(), $service, LocalModel::chat())->start())
        ->toThrow(EngineFailed::class, 'bad model');

    expect((string) file_get_contents($log))
        ->toContain('--unshare-all')
        ->toContain('--die-with-parent')
        ->toContain('chat.gguf')
        ->not->toContain('--share-net');
    expect(is_dir($service->folder))->toBeFalse();
});

it('explains that the programs are missing', function (): void {
    $service = new Service(new Container(new Runtime('/does/not/exist')), 'test', tempFolder());
    new LlamaServer(answers(), $service, LocalModel::chat())->start();
})->throws(EngineFailed::class, 'build-runtime');

it('gives the network to the web search only, and hides its secret', function (): void {
    [$service, $log] = fakeService('exit 1');
    expect(fn() => new SearxngRunner(answers(), $service)->start())->toThrow(EngineFailed::class);

    expect((string) file_get_contents($log))
        ->toContain('--share-net')
        ->toContain('public-only')
        ->not->toContain('secret_key');
});

it('does not give the variables of the user to the programs', function (): void {
    putenv('MY_TOKEN=secret-value');
    [$service] = fakeService('echo "token=[$MY_TOKEN]"; exit 1');

    try {
        new LlamaServer(answers(), $service, LocalModel::chat())->start();
    } finally {
        putenv('MY_TOKEN');
    }
})->throws(EngineFailed::class, 'token=[]');

it('runs the real engine and talks to it through a private file', function (): void {
    $service = new Service(new Container(), 'test');
    $http = $service->client();
    $engine = new LlamaServer($http, $service, LocalModel::embedding());
    $engine->start();

    expect($engine->isReady())
        ->toBeTrue()
        ->and(fileperms($service->folder) & 0o077)
        ->toBe(0);
    $answer = $http->request('POST', 'http://engine/v1/embeddings', ['json' => ['input' => ['hello']]])->toArray();
    expect($answer['data'][0]['embedding'])->toHaveCount(384);

    $engine->stop();
    expect($engine->isReady())->toBeFalse()->and(is_dir($service->folder))->toBeFalse();
});
