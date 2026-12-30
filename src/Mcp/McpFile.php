<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

/**
 * The servers added by the user, next to the other settings and never in the project.
 * The description of the tools is kept too: a server cannot change it after the user has read it.
 */
final readonly class McpFile
{
    public function __construct(
        private string $path,
    ) {}

    /**
     * @return list<McpServer>
     *
     * @throws McpFailed
     */
    public function load(): array
    {
        if (!is_file($this->path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($this->path), associative: true);
        if (!is_array($data)) {
            throw new McpFailed("{$this->path} must contain a JSON object.");
        }

        $servers = [];
        foreach ($data as $name => $server) {
            if (!is_array($server) || !is_string($server['image'] ?? null)) {
                throw new McpFailed("{$this->path}: {$name} is not valid. Remove it, then add it again.");
            }
            $tools = [];
            foreach (is_array($server['tools'] ?? null) ? $server['tools'] : [] as $tool => $info) {
                $tools[] = new McpToolInfo(
                    (string) $tool,
                    is_array($info) && is_string($info['description'] ?? null) ? $info['description'] : '',
                    is_array($info) && is_string($info['schema'] ?? null) ? $info['schema'] : '{}',
                );
            }
            $servers[] = McpServer::fromCommand(
                (string) $name,
                self::texts($server['command'] ?? null),
                $server['image'],
                ($server['network'] ?? false) === true,
                self::texts($server['variables'] ?? null),
            )->with($tools, ($server['legacy'] ?? false) === true);
        }

        return $servers;
    }

    /**
     * @param list<McpServer> $servers
     *
     * @throws McpFailed
     */
    public function save(array $servers): void
    {
        $data = [];
        foreach ($servers as $server) {
            $tools = [];
            foreach ($server->tools as $tool) {
                $tools[$tool->name] = ['description' => $tool->description, 'schema' => $tool->schema];
            }
            $data[$server->name] = [
                'image' => $server->image,
                'command' => $server->command,
                'network' => $server->network,
                'variables' => $server->variables,
                'legacy' => $server->legacy,
                'tools' => $tools,
            ];
        }

        $folder = dirname($this->path);
        if (!is_dir($folder) && !mkdir($folder, 0o700, recursive: true) && !is_dir($folder)) {
            throw new McpFailed("Cannot create {$folder}");
        }

        // Replaced in one move, so that an interruption cannot leave half a file.
        $json = json_encode((object) $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $mask = umask(0o077);
        $written = file_put_contents("{$this->path}.new", "{$json}\n");
        umask($mask);
        if ($written === false || !rename("{$this->path}.new", $this->path)) {
            throw new McpFailed("Cannot write {$this->path}");
        }
    }

    /** @return list<string> */
    private static function texts(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }
}
