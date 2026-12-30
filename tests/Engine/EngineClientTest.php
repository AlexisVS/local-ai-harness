<?php

declare(strict_types=1);

use LocalAiHarness\Engine\ContextFull;
use LocalAiHarness\Engine\EngineClient;
use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\ToolCall;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

function engine(MockResponse|Closure $response): EngineClient
{
    return new EngineClient(new MockHttpClient($response), 'http://127.0.0.1:9931', 'the-key');
}

/** @param array<string, mixed> $message */
function engineAnswer(array $message, string $finish = 'stop'): MockResponse
{
    return new MockResponse((string) json_encode(['choices' => [['message' => $message, 'finish_reason' => $finish]]]));
}

it('returns a text answer', function (): void {
    $reply = engine(engineAnswer(['content' => 'Hello']))->chat([['role' => 'user', 'content' => 'Hi']]);

    expect($reply->text)->toBe('Hello')->and($reply->toolCalls)->toBe([])->and($reply->cutOff)->toBeFalse();
});

it('returns tool calls without decoding their arguments', function (): void {
    $reply = engine(engineAnswer([
        'content' => null,
        'tool_calls' => [['id' => 'a1', 'function' => ['name' => 'read_file', 'arguments' => '{"path":']]],
    ]))->chat([]);

    expect($reply->toolCalls)->toEqual([new ToolCall('a1', 'read_file', '{"path":')]);
});

it('reports an answer that was cut off', function (): void {
    expect(engine(engineAnswer(['content' => 'Hel'], 'length'))->chat([])->cutOff)->toBeTrue();
});

it('sends the key, the tools and the answer format', function (): void {
    $response = engineAnswer(['content' => '{}']);
    engine($response)->chat([['role' => 'user', 'content' => 'Hi']], [['type' => 'function']], ['type' => 'object']);

    $body = json_decode((string) $response->getRequestOptions()['body'], associative: true);

    expect($response->getRequestUrl())
        ->toBe('http://127.0.0.1:9931/v1/chat/completions')
        ->and($response->getRequestOptions()['headers'])
        ->toContain('Authorization: Bearer the-key')
        ->and($body['tools'])
        ->toBe([['type' => 'function']])
        ->and($body['response_format']['json_schema']['schema'])
        ->toBe(['type' => 'object']);
});

it('explains what went wrong', function (MockResponse|Closure $response, string $reason): void {
    expect(fn() => engine($response)->chat([]))->toThrow(EngineFailed::class, $reason);
})->with([
    'stopped' => [fn() => static fn() => throw new TransportException('refused'), 'not running'],
    'wrong key' => [fn() => new MockResponse('{}', ['http_code' => 401]), 'key'],
    'loading' => [fn() => new MockResponse('{}', ['http_code' => 503]), 'loading'],
    'too long' => [
        fn() => new MockResponse('{"error":{"type":"exceed_context_size_error","message":"too big"}}', [
            'http_code' => 400,
        ]),
        'too long',
    ],
    'other error' => [
        fn() => new MockResponse('{"error":{"message":"bad template"}}', ['http_code' => 500]),
        'bad template',
    ],
    'not JSON' => [fn() => new MockResponse('<html>'), 'unexpected answer'],
    'no choice' => [fn() => new MockResponse('{"choices":[]}'), 'unexpected answer'],
]);

it('tells a full conversation apart from other errors', function (): void {
    engine(new MockResponse('{"error":{"type":"exceed_context_size_error"}}', ['http_code' => 400]))->chat([]);
})->throws(ContextFull::class);
