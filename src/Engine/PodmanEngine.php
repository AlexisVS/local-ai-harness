<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Runs llama-server in a container that only this machine can reach. */
final readonly class PodmanEngine implements EngineRunner
{
    /** llama.cpp 1.2.0. A tag can change, a digest cannot. */
    private const string IMAGE = 'ghcr.io/ggml-org/llama.cpp@sha256:e3f7294ef852457f7eaebcd34bf021e26a5d3433d5f8f01183787debd3e109ca';
    private const string MODEL = 'unsloth/Qwen3.5-2B-GGUF:Q4_K_M';
    private const string MODEL_FILE = 'models--unsloth--Qwen3.5-2B-GGUF/snapshots/*/Qwen3.5-2B-Q4_K_M.gguf';
    private const string CONTAINER = 'lah-engine';
    private const string VOLUME = 'lah-models';

    public function __construct(
        private HttpClientInterface $http,
        private string $url,
        private string $key,
        private string $program = 'podman',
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

        return $folder !== '' && glob("{$folder}/" . self::MODEL_FILE) !== [];
    }

    #[\Override]
    public function start(\Closure $progress): void
    {
        $downloaded = $this->isDownloaded();
        $port = parse_url($this->url, PHP_URL_PORT) ?? 80;

        $process = $this->podman(
            [
                'run',
                '-d',
                '--replace',
                ...['--name', self::CONTAINER],
                ...['-p', "127.0.0.1:{$port}:8080"],
                ...['-v', self::VOLUME . ':/models'],
                ...['-e', 'LLAMA_CACHE=/models'],
                // Without a value, Podman takes it from the environment: the key does not show in the list of processes.
                ...['-e', 'LLAMA_API_KEY'],
                self::IMAGE,
                ...['-hf', self::MODEL, '--no-mmproj'],
                // Once the model is there, the engine no longer needs the Internet.
                ...($downloaded ? ['--offline'] : []),
                ...['-c', '8192', '-n', '800', '-np', '1', '--reasoning', 'off'],
            ],
            timeout: null,
        );
        if (!$process->isSuccessful()) {
            throw new EngineFailed('Podman could not start the engine: ' . trim($process->getErrorOutput()));
        }

        while (!$this->isReady()) {
            if (trim($this->podman(['inspect', '-f', '{{.State.Running}}', self::CONTAINER])->getOutput()) !== 'true') {
                $logs = $this->podman(['logs', '--tail', '5', self::CONTAINER]);
                $this->stop();

                throw new EngineFailed('The engine stopped: ' . trim($logs->getOutput() . $logs->getErrorOutput()));
            }
            if (!$downloaded) {
                $progress(sprintf('Downloading the model: %d MB of about 1280', $this->downloadedMegabytes()));
            }
            usleep(500_000);
        }
    }

    #[\Override]
    public function stop(): void
    {
        $this->podman(['rm', '-f', '-t', '3', self::CONTAINER]);
    }

    private function volumeFolder(): string
    {
        return trim($this->podman(['volume', 'inspect', '-f', '{{.Mountpoint}}', self::VOLUME])->getOutput());
    }

    private function downloadedMegabytes(): int
    {
        $files = glob($this->volumeFolder() . '/models--*/blobs/*');
        clearstatcache();

        return intdiv((int) array_sum(array_map(filesize(...), $files === false ? [] : $files)), 1_000_000);
    }

    /** @param list<string> $arguments */
    private function podman(array $arguments, ?int $timeout = 60): Process
    {
        try {
            $process = new Process(
                [$this->program, ...$arguments],
                env: ['LLAMA_API_KEY' => $this->key],
                timeout: $timeout,
            );
            $process->run();
        } catch (ExceptionInterface $error) {
            throw new EngineFailed("Podman does not work: {$error->getMessage()}", previous: $error);
        }

        if ($process->getExitCode() === 127) {
            throw new EngineFailed('Podman is not installed. It is needed to run the engine.');
        }

        return $process;
    }
}
