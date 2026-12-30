<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

/**
 * Speaks the protocol: finds the tools of a server, and calls them.
 *
 * @see https://modelcontextprotocol.io/specification/2026-07-28
 */
final class McpConnection
{
    private const string VERSION = '2026-07-28';
    private const string OLD_VERSION = '2025-11-25';
    private const int MAX_PAGES = 10;

    private readonly StdioTransport $transport;
    private int $lastId = 0;

    /**
     * @param list<string> $command
     * @param array<string, string|false> $environment
     */
    public function __construct(
        array $command,
        array $environment,
        public private(set) bool $legacy = false,
        private readonly int $timeout = 60,
    ) {
        $this->transport = new StdioTransport($command, $environment);
        if ($legacy) {
            $this->initialize();
        }
    }

    /**
     * Finds which protocol the server speaks, then asks for its tools.
     *
     * @return list<McpToolInfo>
     */
    public function tools(): array
    {
        if (!$this->legacy) {
            try {
                $this->request('server/discover');
            } catch (McpFailed $error) {
                if (!$this->transport->isRunning()) {
                    throw $error;
                }
                $this->legacy = true;
                $this->initialize();
            }
        }

        $tools = [];
        $page = [];
        for ($count = 0; $count < self::MAX_PAGES; $count++) {
            $answer = $this->request('tools/list', $page);
            $tools = [...$tools, ...McpToolInfo::all($answer['tools'] ?? null)];
            if (!is_string($answer['nextCursor'] ?? null)) {
                break;
            }
            $page = ['cursor' => $answer['nextCursor']];
        }

        return $tools;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @throws McpFailed
     */
    public function call(string $tool, array $arguments): string
    {
        $answer = $this->request('tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);

        $texts = self::texts($answer['content'] ?? null);
        if ($texts === [] && array_key_exists('structuredContent', $answer)) {
            $texts[] = (string) json_encode(
                $answer['structuredContent'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );
        }

        $text = $texts === [] ? '[no result]' : implode("\n", $texts);
        if (($answer['isError'] ?? false) === true) {
            throw new McpFailed($text);
        }

        return $text;
    }

    public function close(): void
    {
        $this->transport->close();
    }

    private function initialize(): void
    {
        $this->request('initialize', [
            'protocolVersion' => self::OLD_VERSION,
            'capabilities' => (object) [],
            'clientInfo' => self::client(),
        ]);
        $this->transport->send(['method' => 'notifications/initialized']);
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<array-key, mixed>
     *
     * @throws McpFailed
     */
    private function request(string $method, array $parameters = []): array
    {
        if (!$this->legacy) {
            $parameters['_meta'] = [
                'io.modelcontextprotocol/protocolVersion' => self::VERSION,
                'io.modelcontextprotocol/clientCapabilities' => (object) [],
                'io.modelcontextprotocol/clientInfo' => self::client(),
            ];
        }
        $id = ++$this->lastId;
        $this->transport->send(['id' => $id, 'method' => $method, 'params' => (object) $parameters]);

        $end = microtime(true) + $this->timeout;
        while (microtime(true) < $end) {
            $message = $this->transport->read();
            if ($message === null) {
                usleep(10_000);
                continue;
            }
            if (is_string($message['method'] ?? null)) {
                // The server asks something in return. This client offers nothing.
                if (array_key_exists('id', $message)) {
                    $this->transport->send([
                        'id' => $message['id'],
                        'error' => ['code' => -32_601, 'message' => 'Not supported'],
                    ]);
                }
                continue;
            }
            if (($message['id'] ?? null) !== $id) {
                continue;
            }
            if (is_array($message['result'] ?? null)) {
                return $message['result'];
            }

            $error = is_array($message['error'] ?? null) ? $message['error']['message'] ?? null : null;
            throw new McpFailed('The server refused: ' . (is_string($error) ? $error : 'unknown reason'));
        }

        throw new McpFailed("The server did not answer in {$this->timeout} seconds.");
    }

    /** @return array{name: string, version: string} */
    private static function client(): array
    {
        return ['name' => 'local-ai-harness', 'version' => '0.3.0'];
    }

    /** @return list<string> */
    private static function texts(mixed $content): array
    {
        $texts = [];
        foreach (is_array($content) ? $content : [] as $part) {
            if (!is_array($part)) {
                continue;
            }
            $type = is_string($part['type'] ?? null) ? $part['type'] : 'unknown';
            $texts[] = is_string($part['text'] ?? null) ? $part['text'] : "[{$type}, which cannot be shown here]";
        }

        return $texts;
    }
}
