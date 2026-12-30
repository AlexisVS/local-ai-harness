<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

use LocalAiHarness\Runtime\Container;
use LocalAiHarness\Runtime\Network;
use LocalAiHarness\Runtime\Runtime;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Where a server runs: no file of the user, and no Internet once the server is installed. */
final readonly class McpContainer
{
    private McpPrograms $programs;

    /** @param string $data folder where the servers and their programs are installed */
    public function __construct(
        private string $data,
        private Runtime $runtime = new Runtime(),
        ?HttpClientInterface $http = null,
    ) {
        $this->programs = new McpPrograms("{$data}/tools", $http);
    }

    /**
     * Gets what is needed to install this server.
     *
     * @throws McpFailed
     */
    public function prepare(McpServer $server): void
    {
        $this->programs->install($server->command[0] ?? '');
        $cache = $this->cache($server);
        if (!is_dir($cache) && !mkdir($cache, 0o700, recursive: true) && !is_dir($cache)) {
            throw new McpFailed("Cannot create {$cache}");
        }
    }

    /** @throws McpFailed */
    public function connect(McpServer $server, bool $install = false, int $timeout = 60): McpConnection
    {
        return new McpConnection(
            $this->command($server, $install),
            $this->environment($server, $install),
            $server->legacy,
            $timeout,
        );
    }

    /**
     * @return list<string>
     *
     * @throws McpFailed
     */
    public function command(McpServer $server, bool $install = false): array
    {
        $program = $this->programs->folder($server->command[0] ?? '');
        if (!is_dir($program) || !is_dir($this->cache($server))) {
            throw new McpFailed(
                "The files of {$server->name} are missing. Run: harness mcp remove {$server->name}, then add it again.",
            );
        }

        return new Container($this->runtime)->command(
            'engine',
            ['--ro-bind', $program, '/opt', '--bind', $this->cache($server), '/cache'],
            $server->command,
            $install || $server->network ? Network::Internet : Network::None,
        );
    }

    /** @return array<string, string|false> */
    public function environment(McpServer $server, bool $install = false): array
    {
        $variables = [
            'PATH' => '/opt/bin:/opt:/usr/bin:/bin',
            'HOME' => '/cache',
            'npm_config_cache' => '/cache/npm',
            'npm_config_update_notifier' => 'false',
            'UV_CACHE_DIR' => '/cache/uv',
            'UV_TOOL_DIR' => '/cache/tools',
            'UV_PYTHON_INSTALL_DIR' => '/cache/python',
        ];
        if (!$install) {
            // Use what was installed: the server must not change by itself later.
            $variables['npm_config_offline'] = 'true';
            $variables['UV_OFFLINE'] = '1';
        }
        foreach ($server->variables as $name) {
            $value = getenv($name);
            if ($value !== false) {
                $variables[$name] = $value;
            }
        }

        return Container::environment($variables);
    }

    /**
     * Deletes what the server installed.
     *
     * @throws McpFailed
     */
    public function remove(McpServer $server): void
    {
        try {
            new Process(['rm', '-rf', $this->cache($server)])->mustRun();
        } catch (ExceptionInterface $error) {
            throw new McpFailed($error->getMessage(), previous: $error);
        }
    }

    private function cache(McpServer $server): string
    {
        return "{$this->data}/mcp/{$server->name}";
    }
}
