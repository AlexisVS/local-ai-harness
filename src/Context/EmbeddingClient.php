<?php

declare(strict_types=1);

namespace LocalAiHarness\Context;

use LocalAiHarness\Engine\EngineFailed;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Talks to the llama-server that runs the embedding model. */
final readonly class EmbeddingClient implements Embedder
{
    private const int GROUP = 8;
    private const int SHORTEST = 100;

    public function __construct(
        private HttpClientInterface $http,
        private string $url,
        private string $key,
    ) {}

    #[\Override]
    public function embed(array $texts): array
    {
        $vectors = [];
        foreach (array_chunk($texts, self::GROUP) as $group) {
            $vectors = [...$vectors, ...$this->embedGroup($group)];
        }

        return $vectors;
    }

    /**
     * @param non-empty-list<string> $texts
     *
     * @return list<list<float>>
     */
    private function embedGroup(array $texts): array
    {
        try {
            $response = $this->http->request('POST', "{$this->url}/v1/embeddings", [
                'json' => ['input' => $texts],
                'auth_bearer' => $this->key,
                'timeout' => 60,
            ]);
            $status = $response->getStatusCode();
            $data = json_decode($response->getContent(throw: false), associative: true);
        } catch (TransportExceptionInterface) {
            throw new EngineFailed("The embedding engine is not running at {$this->url}, or stopped answering.");
        }

        // Some texts, such as JSON, have many more tokens than others of the same length.
        if ($status === 400 && count($texts) > 1) {
            return array_merge(...array_map(fn(string $text): array => $this->embedGroup([$text]), $texts));
        }
        if ($status === 400 && mb_strlen($texts[0], 'UTF-8') > self::SHORTEST) {
            return $this->embedGroup([mb_substr($texts[0], 0, intdiv(mb_strlen($texts[0], 'UTF-8'), 2), 'UTF-8')]);
        }

        $vectors = [];
        foreach (is_array($data) && is_array($data['data'] ?? null) ? $data['data'] : [] as $item) {
            $index = is_array($item) ? $item['index'] ?? null : null;
            $vector = is_array($item) ? $item['embedding'] ?? null : null;
            if (is_int($index) && is_array($vector) && $vector !== []) {
                $numbers = array_filter($vector, static fn(mixed $n): bool => is_float($n) || is_int($n));
                if (count($numbers) === count($vector)) {
                    $vectors[$index] = array_map(floatval(...), array_values($numbers));
                }
            }
        }
        ksort($vectors);

        if ($status !== 200 || array_keys($vectors) !== array_keys($texts)) {
            throw new EngineFailed("The embedding engine gave an unexpected answer (HTTP {$status}).");
        }

        return array_values($vectors);
    }
}
