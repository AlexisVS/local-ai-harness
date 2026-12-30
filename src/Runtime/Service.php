<?php

declare(strict_types=1);

namespace LocalAiHarness\Runtime;

use LocalAiHarness\Engine\EngineFailed;
use Symfony\Component\HttpClient\CurlHttpClient;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/**
 * A program that answers HTTP requests while the harness runs.
 *
 * It listens on a file in a private folder instead of a port: neither the web pages open in a browser nor the
 * other users can reach it, and several harnesses can run at the same time.
 */
final class Service
{
    /** Seen as /session by the program. */
    public readonly string $folder;
    public readonly string $socket;

    private const int TIMEOUT = 180;

    private ?Process $process = null;

    public function __construct(
        public readonly Container $container,
        string $name,
        string $parent = '',
    ) {
        $this->folder = ($parent === '' ? self::parent() : $parent) . "/lah-{$name}-" . bin2hex(random_bytes(6));
        $this->socket = "{$this->folder}/http.sock";
    }

    public function __destruct()
    {
        $this->stop();
    }

    /** Every request goes to this program, whatever the name in the address. */
    public function client(): CurlHttpClient
    {
        return new CurlHttpClient(['bindto' => $this->socket, 'no_proxy' => '*', 'max_redirects' => 0]);
    }

    /**
     * Starts the program, and returns when it is ready.
     *
     * @param list<string> $command
     * @param array<string, string> $variables
     * @param array<string, string> $files content of the files to put in its folder
     * @param \Closure(): bool $isReady
     *
     * @throws EngineFailed
     */
    public function start(array $command, array $variables, array $files, \Closure $isReady): void
    {
        if (!is_executable($command[0] ?? '')) {
            throw new EngineFailed('The programs of the harness are missing. Run tools/build-runtime.sh first.');
        }
        if (!is_dir($this->folder) && !mkdir($this->folder, 0o700)) {
            throw new EngineFailed("Cannot create {$this->folder}");
        }
        foreach ($files as $name => $content) {
            file_put_contents("{$this->folder}/{$name}", $content);
        }

        // In a file: nobody reads its messages while it runs, and a full pipe would block it.
        $this->process = new Process(
            ['/bin/sh', '-c', 'exec "$@" > "$0" 2>&1', "{$this->folder}/log", ...$command],
            env: Container::environment($variables),
            timeout: null,
        );
        try {
            $this->process->start();
        } catch (ExceptionInterface $error) {
            throw new EngineFailed("Cannot start: {$error->getMessage()}", previous: $error);
        }

        $end = microtime(true) + self::TIMEOUT;
        while (!$isReady()) {
            if (!$this->process->isRunning() || microtime(true) > $end) {
                $log = trim(mb_substr(mb_scrub((string) file_get_contents("{$this->folder}/log"), 'UTF-8'), -600));
                $this->stop();

                throw new EngineFailed("It stopped, or did not start in time: {$log}");
            }
            usleep(100_000);
        }
    }

    public function stop(): void
    {
        $this->process?->stop(3);
        $this->process = null;

        $files = is_dir($this->folder) ? scandir($this->folder) : false;
        if ($files !== false) {
            foreach (array_diff($files, ['.', '..']) as $file) {
                unlink("{$this->folder}/{$file}");
            }
            rmdir($this->folder);
        }
    }

    /** Private to the user, and short: the path of a socket has at most 107 characters. */
    private static function parent(): string
    {
        $folder = (string) getenv('XDG_RUNTIME_DIR');

        return $folder !== '' && is_writable($folder) ? $folder : '/tmp';
    }
}
