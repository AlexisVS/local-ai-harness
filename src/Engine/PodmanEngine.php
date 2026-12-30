<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Runs llama-server in a container that only this machine can reach. */
final readonly class PodmanEngine implements EngineRunner
{
    /** llama.cpp 1.2.0. A tag can change, a digest cannot. */
    private const string IMAGE = 'ghcr.io/ggml-org/llama.cpp@sha256:e3f7294ef852457f7eaebcd34bf021e26a5d3433d5f8f01183787debd3e109ca';
    private const string VOLUME = 'lah-models';

    public function __construct(
        private HttpClientInterface $http,
        private string $url,
        private string $key,
        private LocalModel $model,
        private Podman $podman = new Podman(),
    ) {}

    #[\Override]
    public function isReady(): bool
    {
        try {
            return $this->http->request('GET', "{$this->url}/health", ['timeout' => 3])->getStatusCode() === 200;
        } catch (TransportExceptionInterface) {
            return false;
        }
    }

    #[\Override]
    public function isDownloaded(): bool
    {
        $folder = $this->volumeFolder();

        return $folder !== '' && glob("{$folder}/{$this->modelFolder()}/snapshots/*/{$this->model->file}") !== [];
    }

    #[\Override]
    public function start(\Closure $progress): void
    {
        $downloaded = $this->isDownloaded();

        $this->podman->start(
            $this->model->container,
            $this->url,
            [
                ...['-v', self::VOLUME . ':/models'],
                ...['-e', 'LLAMA_CACHE=/models'],
                self::IMAGE,
                ...['-hf', $this->model->repository, '-hff', $this->model->file],
                // Once the model is there, the engine no longer needs the Internet.
                ...($downloaded ? ['--offline'] : []),
                ...$this->model->arguments,
            ],
            ['LLAMA_API_KEY' => $this->key],
        );
        $this->podman->wait($this->model->container, $this->isReady(...), function () use (
            $downloaded,
            $progress,
        ): void {
            if (!$downloaded) {
                $progress(sprintf('Downloading the model: %d MB', $this->downloadedMegabytes()));
            }
        });
    }

    #[\Override]
    public function stop(): void
    {
        $this->podman->remove($this->model->container);
    }

    #[\Override]
    public function description(): string
    {
        return $this->model->description;
    }

    private function modelFolder(): string
    {
        return 'models--' . str_replace('/', '--', $this->model->repository);
    }

    private function volumeFolder(): string
    {
        return trim($this->podman->run(['volume', 'inspect', '-f', '{{.Mountpoint}}', self::VOLUME])->getOutput());
    }

    private function downloadedMegabytes(): int
    {
        $files = glob("{$this->volumeFolder()}/{$this->modelFolder()}/blobs/*");
        clearstatcache();

        return intdiv((int) array_sum(array_map(filesize(...), $files === false ? [] : $files)), 1_000_000);
    }
}
