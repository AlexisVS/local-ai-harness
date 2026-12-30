<?php

declare(strict_types=1);

namespace LocalAiHarness\Web;

use LocalAiHarness\Engine\EngineRunner;
use LocalAiHarness\Engine\Podman;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Runs SearXNG in a container that only this machine can reach. */
final readonly class SearxngRunner implements EngineRunner
{
    /** SearXNG 2026.12.29. A tag can change, a digest cannot. */
    private const string IMAGE = 'docker.io/searxng/searxng@sha256:98cd9865379b7e9140baffe5f2f6682a707ace5360c1f8dc4b47ae94f3790fa8';
    private const string CONTAINER = 'lah-search';

    /** The answers in JSON are off by default. */
    private const string START = <<<'SH'
        printf '%s' "$SEARCH_SETTINGS" > /etc/searxng/settings.yml
        unset SEARCH_SETTINGS
        exec /usr/local/searxng/entrypoint.sh
        SH;

    public function __construct(
        private HttpClientInterface $http,
        private string $url,
        private Podman $podman = new Podman(),
    ) {}

    #[\Override]
    public function isReady(): bool
    {
        try {
            return $this->http->request('GET', "{$this->url}/healthz", ['timeout' => 3])->getStatusCode() === 200;
        } catch (TransportExceptionInterface) {
            return false;
        }
    }

    #[\Override]
    public function isDownloaded(): bool
    {
        return $this->podman->run(['image', 'exists', self::IMAGE])->isSuccessful();
    }

    #[\Override]
    public function description(): string
    {
        return 'the web search (about 100 MB)';
    }

    #[\Override]
    public function start(\Closure $progress): void
    {
        // JSON is also valid YAML.
        $settings = json_encode([
            'use_default_settings' => true,
            'server' => ['secret_key' => bin2hex(random_bytes(24)), 'limiter' => false],
            'search' => ['formats' => ['html', 'json']],
        ], JSON_THROW_ON_ERROR);

        $this->podman->start(
            self::CONTAINER,
            $this->url,
            ['--entrypoint', '/bin/sh', self::IMAGE, '-c', self::START],
            ['SEARCH_SETTINGS' => $settings],
        );
        $this->podman->wait(self::CONTAINER, $this->isReady(...), static fn(): null => null);
    }

    #[\Override]
    public function stop(): void
    {
        $this->podman->remove(self::CONTAINER);
    }
}
