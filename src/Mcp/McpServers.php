<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

use LocalAiHarness\Context\LongText;

/** The servers of a session. Each one starts the first time one of its tools is called. */
final class McpServers
{
    /** @var array<string, McpConnection> */
    private array $connections = [];

    /** @param list<McpServer> $servers */
    public function __construct(
        private readonly array $servers,
        private readonly McpContainer $container = new McpContainer(),
    ) {}

    /** @return list<McpTool> */
    public function tools(LongText $longText): array
    {
        $tools = [];
        foreach ($this->servers as $server) {
            foreach ($server->tools as $info) {
                $tools[] = new McpTool($server, $info, $this, $longText);
            }
        }

        return $tools;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @throws McpFailed
     */
    public function call(McpServer $server, string $tool, array $arguments): string
    {
        $this->connections[$server->name] ??= new McpConnection($this->container->command($server), $server->legacy);

        try {
            return $this->connections[$server->name]->call($tool, $arguments);
        } catch (McpFailed $error) {
            // The next call starts it again, whatever went wrong.
            unset($this->connections[$server->name]);

            throw $error;
        }
    }
}
