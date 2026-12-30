<?php

declare(strict_types=1);

namespace LocalAiHarness\Engine;

use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/** Runs podman, and starts containers that only this machine can reach. */
final readonly class Podman
{
    public function __construct(
        private string $program = 'podman',
    ) {}

    /**
     * Starts a container whose service listens on port 8080.
     *
     * @param list<string> $arguments options, image, and arguments of the image
     * @param array<string, string> $secrets variables that must not show in the list of processes
     *
     * @throws EngineFailed
     */
    public function start(string $container, string $url, array $arguments, array $secrets): void
    {
        $port = parse_url($url, PHP_URL_PORT) ?? 80;
        $options = ['run', '-d', '--replace', '--name', $container, '-p', "127.0.0.1:{$port}:8080"];
        foreach (array_keys($secrets) as $name) {
            // Without a value, Podman takes it from the environment.
            array_push($options, '-e', $name);
        }

        $process = $this->run([...$options, ...$arguments], $secrets, timeout: null);
        if (!$process->isSuccessful()) {
            throw new EngineFailed("Podman could not start {$container}: " . trim($process->getErrorOutput()));
        }
    }

    /**
     * Returns when the service in the container is ready.
     *
     * @param \Closure(): bool $isReady
     * @param \Closure(): void $waiting called while it starts
     *
     * @throws EngineFailed when the container stops
     */
    public function wait(string $container, \Closure $isReady, \Closure $waiting): void
    {
        while (!$isReady()) {
            if (trim($this->run(['inspect', '-f', '{{.State.Running}}', $container])->getOutput()) !== 'true') {
                $logs = $this->run(['logs', '--tail', '5', $container]);
                $this->remove($container);

                throw new EngineFailed("{$container} stopped: " . trim($logs->getOutput() . $logs->getErrorOutput()));
            }
            $waiting();
            usleep(500_000);
        }
    }

    /** @throws EngineFailed */
    public function remove(string $container): void
    {
        $this->run(['rm', '-f', '-t', '3', $container]);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     *
     * @throws EngineFailed when podman itself does not work
     */
    public function run(array $arguments, array $environment = [], ?int $timeout = 60): Process
    {
        try {
            $process = new Process([$this->program, ...$arguments], env: $environment, timeout: $timeout);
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
