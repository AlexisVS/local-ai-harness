<?php

declare(strict_types=1);

namespace LocalAiHarness\Web;

use LocalAiHarness\Tool\ToolFailed;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Asks SearXNG, which asks several public search engines and puts their answers together. */
final readonly class SearxngClient
{
    private const int MAX_RESULTS = 5;
    private const int MAX_TEXT = 300;

    public function __construct(
        private HttpClientInterface $http,
        private string $url,
    ) {}

    /**
     * @return list<SearchResult>
     *
     * @throws ToolFailed
     */
    public function search(string $words): array
    {
        try {
            $response = $this->http->request('GET', "{$this->url}/search", [
                'query' => ['q' => $words, 'format' => 'json'],
                'timeout' => 20,
            ]);
            $status = $response->getStatusCode();
            $answer = json_decode($response->getContent(throw: false), associative: true);
        } catch (TransportExceptionInterface) {
            throw new ToolFailed("The web search is not running at {$this->url}, or stopped answering.");
        }
        if ($status !== 200 || !is_array($answer) || !is_array($answer['results'] ?? null)) {
            throw new ToolFailed("The web search does not work (HTTP {$status}).");
        }

        $results = [];
        foreach ($answer['results'] as $result) {
            $url = is_array($result) ? self::text($result['url'] ?? null) : '';
            // The other addresses could not be read anyway.
            if (is_array($result) && str_starts_with($url, 'https://')) {
                $results[] = new SearchResult(
                    self::text($result['title'] ?? null),
                    $url,
                    mb_substr(self::text($result['content'] ?? null), 0, self::MAX_TEXT, 'UTF-8'),
                );
            }
        }

        $blocked = self::blocked($answer['unresponsive_engines'] ?? null);
        if ($results === [] && $blocked !== '') {
            throw new ToolFailed("The search engines did not answer: {$blocked}. Try again later.");
        }

        return array_slice($results, 0, self::MAX_RESULTS);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', mb_scrub($value, 'UTF-8'))) : '';
    }

    /** The engines that refused to answer, and why. */
    private static function blocked(mixed $engines): string
    {
        $names = array_map(
            static fn(array $engine): string => (
                self::text($engine[0] ?? null) . ' (' . self::text($engine[1] ?? null) . ')'
            ),
            array_filter(is_array($engines) ? $engines : [], is_array(...)),
        );

        return implode(', ', $names);
    }
}
