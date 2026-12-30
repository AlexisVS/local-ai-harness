<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Talks to llama-server. This is the only class that knows its HTTP format. */
final readonly class EngineClient implements Engine
{
    /** Reading a full context takes almost two minutes on a laptop processor. */
    private const int TIMEOUT = 300;

    public function __construct(
        private HttpClientInterface $http,
        private string $url,
        private string $key,
    ) {}

    #[\Override]
    public function chat(array $messages, array $tools = [], ?array $schema = null): Reply
    {
        $body = ['messages' => $messages, 'temperature' => 0];
        if ($tools !== []) {
            $body['tools'] = $tools;
        }
        if ($schema !== null) {
            $body['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'answer', 'schema' => $schema],
            ];
        }

        try {
            $response = $this->http->request('POST', "{$this->url}/v1/chat/completions", [
                'json' => $body,
                'auth_bearer' => $this->key === '' ? null : $this->key,
                'timeout' => self::TIMEOUT,
            ]);
            $status = $response->getStatusCode();
            $data = json_decode($response->getContent(throw: false), associative: true);
        } catch (TransportExceptionInterface) {
            throw new EngineFailed("The engine is not running at {$this->url}, or stopped answering.");
        }

        if ($status !== 200) {
            throw self::failure($status, $data);
        }

        return self::reply($data);
    }

    private static function failure(int $status, mixed $data): EngineFailed
    {
        $error = is_array($data) && is_array($data['error'] ?? null) ? $data['error'] : [];
        $message = is_string($error['message'] ?? null) ? $error['message'] : 'no details';

        return match (true) {
            $status === 401 => new EngineFailed('The engine refused the key.'),
            $status === 503 => new EngineFailed('The engine is still loading the model, try again in a moment.'),
            ($error['type'] ?? null) === 'exceed_context_size_error' => new ContextFull(
                'The conversation is too long for the model.',
            ),
            default => new EngineFailed("The engine failed (HTTP {$status}): {$message}"),
        };
    }

    private static function reply(mixed $data): Reply
    {
        $choice = is_array($data) && is_array($data['choices'] ?? null) ? $data['choices'][0] ?? null : null;
        $message = is_array($choice) ? $choice['message'] ?? null : null;
        if (!is_array($choice) || !is_array($message)) {
            throw new EngineFailed('The engine gave an unexpected answer.');
        }

        $calls = [];
        foreach (is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [] as $call) {
            $function = is_array($call) ? $call['function'] ?? null : null;
            if (!is_array($call) || !is_array($function)) {
                throw new EngineFailed('The engine gave an unexpected answer.');
            }
            $calls[] = new ToolCall(
                self::text($call['id'] ?? null),
                self::text($function['name'] ?? null),
                self::text($function['arguments'] ?? null),
            );
        }

        return new Reply(
            self::text($message['content'] ?? null),
            $calls,
            ($choice['finish_reason'] ?? null) === 'length',
        );
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
