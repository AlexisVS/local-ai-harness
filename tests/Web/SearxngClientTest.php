<?php

declare(strict_types=1);

use LocalAiHarness\Tool\ToolFailed;
use LocalAiHarness\Web\SearxngClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** @param array<string, mixed> $answer */
function searchWeb(array $answer, int $status = 200): array
{
    $http = new MockHttpClient(new MockResponse((string) json_encode($answer), ['http_code' => $status]));

    return new SearxngClient($http, 'http://127.0.0.1:9933')->search('php & co');
}

it('gives the first results that can be read', function (): void {
    $result = static fn(string $url): array => ['url' => $url, 'title' => "T\n1", 'content' => str_repeat('a', 900)];
    $urls = [
        'http://old.example/',
        'ftp://x.example/',
        ...array_map(static fn(int $i): string => "https://example.com/{$i}", range(1, 9)),
    ];
    $found = searchWeb(['results' => array_map($result, $urls)]);

    expect(array_column($found, 'url'))->toBe(array_slice($urls, 2, 5));
    expect($found[0]->title)->toBe('T 1')->and(mb_strlen($found[0]->text))->toBeLessThanOrEqual(300);
});

it('sends the words as they are', function (): void {
    $asked = '';
    $http = new MockHttpClient(static function (string $method, string $url) use (&$asked): MockResponse {
        $asked = $url;

        return new MockResponse('{"results": []}');
    });
    new SearxngClient($http, 'http://127.0.0.1:9933')->search('a & b=c#d');
    parse_str((string) parse_url($asked, PHP_URL_QUERY), $query);

    expect($query)->toMatchArray(['q' => 'a & b=c#d', 'format' => 'json']);
});

it('tells "nothing found" apart from blocked search engines', function (): void {
    expect(searchWeb(['results' => [], 'unresponsive_engines' => []]))->toBe([]);
    expect(fn() => searchWeb(['results' => [], 'unresponsive_engines' => [['google', 'CAPTCHA'], ['bing', 'timeout']]]))
        ->toThrow(ToolFailed::class, 'google (CAPTCHA), bing (timeout)');
});

it('explains that the search does not work', function (): void {
    searchWeb([], 500);
})->throws(ToolFailed::class, '500');
