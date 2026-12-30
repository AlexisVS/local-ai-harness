<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

use LocalAiHarness\Runtime\Service;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Runs llama-server, which has no access to the network nor to the files of the user. */
final readonly class LlamaServer implements EngineRunner
{
    public function __construct(
        private HttpClientInterface $http,
        private Service $service,
        private LocalModel $model,
    ) {}

    #[\Override]
    public function isReady(): bool
    {
        if (!file_exists($this->service->socket)) {
            return false;
        }

        try {
            return $this->http->request('GET', 'http://engine/health', ['timeout' => 3])->getStatusCode() === 200;
        } catch (TransportExceptionInterface) {
            return false;
        }
    }

    #[\Override]
    public function start(): void
    {
        $container = $this->service->container;

        $this->service->start(
            $container->command(
                'engine',
                [
                    ...['--ro-bind', "{$container->runtime->folder}/models", '/models'],
                    ...['--bind', $this->service->folder, '/session'],
                ],
                [
                    '/app/llama-server',
                    ...['-m', "/models/{$this->model->file}", '--host', '/session/http.sock'],
                    ...$this->model->arguments,
                ],
            ),
            ['LD_LIBRARY_PATH' => '/app'],
            [],
            $this->isReady(...),
        );
    }

    #[\Override]
    public function stop(): void
    {
        $this->service->stop();
    }
}
