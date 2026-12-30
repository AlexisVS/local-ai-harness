<?php

declare(strict_types=1);

use LocalAiHarness\Tool\ToolFailed;
use LocalAiHarness\Web\PageFetcher;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** @param list<MockResponse> $responses */
function fetchPage(string $url, array $responses, string $address = '93.184.215.14'): object
{
    $fetcher = new PageFetcher(fakeWeb($responses, $address));

    return $fetcher->fetch($fetcher->check($url));
}

function page(
    string $body,
    string $type = 'text/html; charset=utf-8',
    int $status = 200,
    array $headers = [],
): MockResponse {
    return new MockResponse($body, [
        'http_code' => $status,
        'response_headers' => ['content-type' => $type, ...$headers],
    ]);
}

it('reads a web page', function (): void {
    $page = fetchPage('https://example.com/a?b=1#part', [page('<title>T</title><p>Hi</p>')]);

    expect($page->title)->toBe('T')->and($page->text)->toBe('Hi')->and($page->url)->toBe('https://example.com/a?b=1');
});

it('reads plain text and JSON as they are', function (string $type): void {
    expect(fetchPage('https://example.com/a', [page('{"a": "<b>"}', $type)])->text)->toBe('{"a": "<b>"}');
})->with(['text/plain', 'application/json', 'text/markdown; charset=UTF-8']);

it('understands an old encoding', function (): void {
    expect(fetchPage('https://example.com', [page("<p>Caf\xe9</p>", 'text/html; charset=iso-8859-1')])->text)
        ->toBe('Café');
});

it('refuses an address before asking the user', function (string $url): void {
    new PageFetcher(new MockHttpClient([]))->check($url);
})->with([
    'http://example.com',
    'file:///etc/passwd',
    'ftp://example.com',
    'https://user:secret@example.com',
    'https://example.com:8443/',
    'https://127.0.0.1/',
    'https://localhost/',
    'https://[::1]/',
    'https://192.168.1.1/',
    'https://printer/',
    "https://example.com/\nx",
    'example.com',
    '',
])->throws(ToolFailed::class);

it('refuses a name that leads to a private address', function (string $address): void {
    fetchPage('https://example.com', [page('secret')], $address);
})->with(['127.0.0.1', '192.168.1.1', '10.0.0.1', '169.254.169.254', '::1', '::ffff:127.0.0.1'])->throws(
    ToolFailed::class,
    'blocked',
);

it('follows a redirect inside the same site', function (): void {
    $moved = page('', status: 301, headers: ['location' => '/new']);

    expect(fetchPage('https://example.com/old', [$moved, page('<p>New</p>')])->text)->toBe('New');
});

it('does not follow a redirect to another site: the user did not approve it', function (): void {
    fetchPage('https://example.com', [page('', status: 302, headers: ['location' => 'https://evil.example/x'])]);
})->throws(ToolFailed::class, 'https://evil.example/x');

it('gives up on redirects that never end', function (): void {
    fetchPage('https://example.com', array_fill(0, 10, page('', status: 302, headers: ['location' => '/again'])));
})->throws(ToolFailed::class);

it('refuses what it cannot use', function (MockResponse $response, string $reason): void {
    expect(fn() => fetchPage('https://example.com', [$response]))->toThrow(ToolFailed::class, $reason);
})->with([
    'missing' => fn() => [page('no', status: 404), '404'],
    'image' => fn() => [page('x', 'image/png'), 'image/png'],
    'empty' => fn() => [page('<script>app()</script>'), 'no text'],
    'too big' => fn() => [page(str_repeat('a', PageFetcher::MAX_BYTES + 1), 'text/plain'), 'too big'],
    'network' => fn() => [new MockResponse('', ['error' => 'no route']), 'no route'],
]);

it('ignores an encoding that does not exist', function (): void {
    expect(fetchPage('https://example.com', [page('<p>Hi</p>', 'text/html; charset=nonsense')])->text)->toBe('Hi');
});
