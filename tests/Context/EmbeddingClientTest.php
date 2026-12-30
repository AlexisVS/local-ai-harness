<?php

declare(strict_types=1);

use LocalAiHarness\Context\EmbeddingClient;
use LocalAiHarness\Engine\EngineFailed;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

it('sends the texts in small groups and keeps their order', function (): void {
    $sizes = [];
    $http = new MockHttpClient(static function (string $method, string $url, array $options) use (
        &$sizes,
    ): MockResponse {
        $texts = json_decode($options['body'], associative: true)['input'];
        $sizes[] = count($texts);
        $data = array_map(
            static fn(int $i, string $text): array => ['index' => $i, 'embedding' => [(float) $text]],
            array_keys($texts),
            $texts,
        );

        // The order of the answer is not guaranteed: the index is.
        return new MockResponse((string) json_encode(['data' => array_reverse($data)]));
    });
    $vectors = new EmbeddingClient($http, 'http://127.0.0.1:9932', 'k')->embed(array_map(strval(...), range(1, 20)));

    expect($vectors)->toEqual(array_map(static fn(int $i): array => [(float) $i], range(1, 20)));
    expect(max($sizes))->toBeLessThanOrEqual(8);
});

it('refuses an unexpected answer', function (string $body, int $status): void {
    $http = new MockHttpClient(new MockResponse($body, ['http_code' => $status]));

    new EmbeddingClient($http, 'http://127.0.0.1:9932', 'k')->embed(['a']);
})->with([
    'error' => ['{"error":{"message":"no"}}', 500],
    'not JSON' => ['hello', 200],
    'missing vector' => ['{"data":[]}', 200],
    'not numbers' => ['{"data":[{"index":0,"embedding":["a"]}]}', 200],
])->throws(EngineFailed::class);

it('shortens a text that has too many tokens, without failing for the others', function (): void {
    $http = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
        $texts = json_decode($options['body'], associative: true)['input'];
        foreach ($texts as $text) {
            if (strlen($text) > 300) {
                return new MockResponse('{"error":{"message":"too large"}}', ['http_code' => 400]);
            }
        }
        $vector = static fn(int $i): array => ['index' => $i, 'embedding' => [(float) strlen($texts[$i])]];

        return new MockResponse((string) json_encode(['data' => array_map($vector, array_keys($texts))]));
    });
    $texts = ['ab', str_repeat('é', 350), 'abc'];

    expect(new EmbeddingClient($http, 'http://127.0.0.1:9932', 'k')->embed($texts))->toEqual([[2.0], [174.0], [3.0]]);
});

it('does not try forever when the engine refuses everything', function (): void {
    $http = new MockHttpClient(static fn(): MockResponse => new MockResponse('{}', ['http_code' => 400]));

    new EmbeddingClient($http, 'http://127.0.0.1:9932', 'k')->embed(['a', str_repeat('b', 700)]);
})->throws(EngineFailed::class);
