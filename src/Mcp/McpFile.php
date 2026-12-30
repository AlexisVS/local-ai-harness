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
        return array_values(array_filter(
            $this->read(),
            static fn(mixed $server): bool => $server instanceof McpServer,
        ));
    }

    /**
     * The servers that this version cannot run, such as the container images of version 0.2.0.
     *
     * @return array<string, string> why, by name
     *
     * @throws McpFailed
     */
    public function unusable(): array
    {
        return array_filter($this->read(), is_string(...));
    }

    /** @throws McpFailed */
    public function forget(string $name): void
    {
        $data = $this->data();
        unset($data[$name]);
        $this->write($data);
    }

    /**
     * @param list<McpServer> $servers
     *
     * @throws McpFailed
     */
    public function save(array $servers): void
    {
        // What cannot be used stays there: only the user removes it.
        $data = array_intersect_key($this->data(), $this->unusable());
        foreach ($servers as $server) {
            $tools = [];
            foreach ($server->tools as $tool) {
                $tools[$tool->name] = ['description' => $tool->description, 'schema' => $tool->schema];
            }
            $data[$server->name] = [
                'command' => $server->command,
                'network' => $server->network,
                'variables' => $server->variables,
                'legacy' => $server->legacy,
                'tools' => $tools,
            ];
        }
        $this->write($data);
    }

    /**
     * @return array<string, McpServer|string> the server, or why it cannot be used
     *
     * @throws McpFailed
     */
    private function read(): array
    {
        $servers = [];
        foreach ($this->data() as $name => $server) {
            if (!is_array($server)) {
                $servers[$name] = 'Its settings are not valid.';
                continue;
            }
            $tools = [];
            foreach (is_array($server['tools'] ?? null) ? $server['tools'] : [] as $tool => $info) {
                $tools[] = new McpToolInfo(
                    (string) $tool,
                    is_array($info) && is_string($info['description'] ?? null) ? $info['description'] : '',
                    is_array($info) && is_string($info['schema'] ?? null) ? $info['schema'] : '{}',
                );
            }

            try {
                $servers[$name] = McpServer::fromCommand(
                    $name,
                    self::texts($server['command'] ?? null),
                    ($server['network'] ?? false) === true,
                    self::texts($server['variables'] ?? null),
                )->with($tools, ($server['legacy'] ?? false) === true);
            } catch (McpFailed $error) {
                $servers[$name] = $error->getMessage();
            }
        }

        return $servers;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws McpFailed
     */
    private function data(): array
    {
        if (!is_file($this->path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($this->path), associative: true);
        if (!is_array($data)) {
            throw new McpFailed("{$this->path} must contain a JSON object.");
        }

        return array_combine(array_map(strval(...), array_keys($data)), $data);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws McpFailed
     */
    private function write(array $data): void
    {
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
