<?php

declare(strict_types=1);

namespace LocalAiHarness\Web;

use LocalAiHarness\Engine\EngineRunner;
use LocalAiHarness\Runtime\Network;
use LocalAiHarness\Runtime\Service;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Runs SearXNG, which needs the Internet but does not see the files of the user. */
final readonly class SearxngRunner implements EngineRunner
{
    public function __construct(
        private HttpClientInterface $http,
        private Service $service,
    ) {}

    #[\Override]
    public function isReady(): bool
    {
        if (!file_exists($this->service->socket)) {
            return false;
        }

        try {
            return $this->http->request('GET', 'http://search/healthz', ['timeout' => 3])->getStatusCode() === 200;
        } catch (TransportExceptionInterface) {
            return false;
        }
    }

    #[\Override]
    public function start(): void
    {
        // JSON is also valid YAML. The answers in JSON are off by default.
        $settings = json_encode([
            'use_default_settings' => true,
            'server' => ['secret_key' => bin2hex(random_bytes(24)), 'limiter' => false],
            'search' => ['formats' => ['html', 'json']],
        ], JSON_THROW_ON_ERROR);

        $this->service->start(
            $this->service->container->command(
                'search',
                [
                    ...['--bind', $this->service->folder, '/session'],
                    ...['--tmpfs', '/var/cache/searxng', '--chdir', '/usr/local/searxng'],
                ],
                ['/usr/local/searxng/.venv/bin/granian', 'searx.webapp:app'],
                Network::Internet,
            ),
            [
                'SEARXNG_SETTINGS_PATH' => '/session/settings.yml',
                'SSL_CERT_FILE' => '/etc/ssl/certs/ca-certificates.crt',
                'GRANIAN_UDS' => '/session/http.sock',
                'GRANIAN_INTERFACE' => 'wsgi',
                'GRANIAN_WEBSOCKETS' => 'false',
                'GRANIAN_BLOCKING_THREADS' => '4',
            ],
            ['settings.yml' => $settings],
            $this->isReady(...),
        );
    }

    #[\Override]
    public function stop(): void
    {
        $this->service->stop();
    }
}
