<?php

declare(strict_types=1);

namespace LocalAiHarness\Web;

use LocalAiHarness\Context\LongText;
use LocalAiHarness\Tool\ToolFailed;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Downloads a public page. It cannot reach this machine nor the local network. */
final readonly class PageFetcher
{
    public const int MAX_BYTES = 3_000_000;
    private const int MAX_REDIRECTS = 5;

    private HttpClientInterface $http;

    public function __construct(HttpClientInterface $http)
    {
        // A public name can lead to a private address, so this looks at the address really used.
        $this->http = new NoPrivateNetworkHttpClient($http);
    }

    /**
     * Refuses what must never be downloaded. Returns the address that will be used.
     *
     * @throws ToolFailed
     */
    public function check(string $url): string
    {
        $parts = preg_match('/^[\x21-\x7E]+$/', $url) === 1 ? parse_url($url) : false;
        $host = is_array($parts) ? $parts['host'] ?? '' : '';

        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || $host === '') {
            throw new ToolFailed('The address must be complete and start with https://');
        }
        if (array_key_exists('user', $parts) || array_key_exists('pass', $parts) || ($parts['port'] ?? 443) !== 443) {
            throw new ToolFailed('The address must not contain a password or a port.');
        }
        if (!str_contains($host, '.') || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            throw new ToolFailed('Only public web sites are allowed.');
        }

        return explode('#', $url, 2)[0];
    }

    /** @throws ToolFailed */
    public function fetch(string $url): Page
    {
        $host = parse_url($url, PHP_URL_HOST);

        try {
            for ($count = 0; $count <= self::MAX_REDIRECTS; $count++) {
                $response = $this->http->request('GET', $url, [
                    'max_redirects' => 0,
                    'timeout' => 15,
                    'max_duration' => 30,
                    'headers' => [
                        'User-Agent' => 'local-ai-harness',
                        'Accept' => 'text/html, text/*, application/json',
                    ],
                ]);
                $status = $response->getStatusCode();
                if ($status < 300 || $status >= 400 || !is_string($next = $response->getInfo('redirect_url'))) {
                    return $this->read($response, $url, $status);
                }

                $url = $this->check($next);
                if (parse_url($url, PHP_URL_HOST) !== $host) {
                    throw new ToolFailed("This page moved to another site. If it is useful, ask for it: {$url}");
                }
            }
        } catch (ExceptionInterface $error) {
            throw new ToolFailed("The page could not be downloaded: {$error->getMessage()}", previous: $error);
        }

        throw new ToolFailed('The page could not be downloaded: too many redirects.');
    }

    private function read(ResponseInterface $response, string $url, int $status): Page
    {
        if ($status !== 200) {
            throw new ToolFailed("The site answered with an error: {$status}");
        }

        $header = strtolower($response->getHeaders(throw: false)['content-type'][0] ?? 'text/html');
        $type = trim(explode(';', $header)[0]);
        $isHtml = in_array($type, ['text/html', 'application/xhtml+xml'], strict: true);
        if (!$isHtml && !str_starts_with($type, 'text/') && $type !== 'application/json') {
            throw new ToolFailed("This is not a page with text: {$type}");
        }

        $body = '';
        foreach ($this->http->stream($response) as $chunk) {
            $body .= $chunk->getContent();
            if (strlen($body) > self::MAX_BYTES) {
                $response->cancel();
                throw new ToolFailed('This page is too big.');
            }
        }

        $found = [];
        $encoding = preg_match('/charset="?([a-z0-9_-]+)/', $header, $found) === 1 ? $found[1] : null;
        [$title, $text] = $isHtml ? self::html($body, $encoding) : ['', mb_scrub($body, 'UTF-8')];
        if (trim($text) === '') {
            throw new ToolFailed('There is no text in this page. It may need JavaScript, which is not supported.');
        }

        return new Page($url, $title, mb_substr($text, 0, LongText::MAX_KEPT, 'UTF-8'));
    }

    /** @return array{string, string} */
    private static function html(string $body, ?string $encoding): array
    {
        try {
            return HtmlToText::convert($body, $encoding);

            // @mago-expect analysis:avoid-catching-error
        } catch (\ValueError) {
            // The site announced an encoding that does not exist: the page itself may say the right one.
            return HtmlToText::convert($body);
        }
    }
}
