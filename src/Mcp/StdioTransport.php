<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/** Runs a server and exchanges JSON messages with it, one per line, on its standard input and output. */
final class StdioTransport
{
    private const int MAX_BYTES = 10_000_000;

    private readonly Process $process;
    private readonly InputStream $input;

    /** What was received after the last complete line. */
    private string $received = '';

    /**
     * @param list<string> $command
     * @param array<string, string|false> $environment
     */
    public function __construct(array $command, array $environment)
    {
        $this->input = new InputStream();
        $this->process = new Process($command, env: $environment, input: $this->input, timeout: null);

        try {
            $this->process->start();
        } catch (ExceptionInterface $error) {
            throw new McpFailed("The server cannot start: {$error->getMessage()}", previous: $error);
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    public function isRunning(): bool
    {
        return $this->process->isRunning();
    }

    public function close(): void
    {
        // The end of its input tells the server to stop.
        $this->input->close();
        $this->process->stop(3);
    }

    /** @param array<string, mixed> $message */
    public function send(array $message): void
    {
        $json = json_encode(
            ['jsonrpc' => '2.0', ...$message],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $this->input->write("{$json}\n");
    }

    /**
     * The next message, or null when there is none yet.
     *
     * @return array<array-key, mixed>|null
     */
    public function read(): ?array
    {
        $isRunning = $this->process->isRunning();
        $this->received .= $this->process->getIncrementalOutput();
        $this->process->clearOutput();

        if (strlen($this->received) > self::MAX_BYTES) {
            $this->close();
            throw new McpFailed('The answer of the server is too long.');
        }
        if (!str_contains($this->received, "\n")) {
            if (!$isRunning) {
                $reason = trim(mb_substr(mb_scrub($this->process->getErrorOutput(), 'UTF-8'), -400, encoding: 'UTF-8'));
                throw new McpFailed("The server stopped. {$reason}");
            }

            return null;
        }

        [$line, $this->received] = explode("\n", $this->received, 2);
        $message = json_decode($line, associative: true);

        // Some servers also write their logs here.
        return is_array($message) ? $message : [];
    }
}
