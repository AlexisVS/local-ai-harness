<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/** The container of a server: no file of the user, and no Internet once the server is installed. */
final readonly class McpContainer
{
    public function __construct(
        private string $program = 'podman',
    ) {}

    /** @return list<string> */
    public function command(McpServer $server, bool $install = false): array
    {
        $variables = [
            'HOME=/cache',
            'npm_config_cache=/cache/npm',
            'npm_config_update_notifier=false',
            'UV_CACHE_DIR=/cache/uv',
            'UV_TOOL_DIR=/cache/tools',
            // Use what was installed: the server must not change by itself later.
            ...($install ? [] : ['npm_config_offline=true', 'UV_OFFLINE=1']),
            // Only the name: Podman takes the value from the environment, and it is written nowhere.
            ...$server->variables,
        ];

        $options = [];
        foreach ($variables as $variable) {
            array_push($options, '-e', $variable);
        }

        return [
            $this->program,
            ...['run', '-i', '--rm', '--init'],
            ...['--cap-drop', 'all', '--security-opt', 'no-new-privileges'],
            ...['--read-only', '--tmpfs', '/tmp', '--memory', '1g', '--pids-limit', '256'],
            ...($install || $server->network ? [] : ['--network', 'none']),
            ...['-v', self::volume($server) . ':/cache'],
            ...$options,
            $server->image,
            ...$server->command,
        ];
    }

    /** Deletes what the server installed. */
    public function remove(McpServer $server): void
    {
        try {
            new Process([$this->program, 'volume', 'rm', '-f', self::volume($server)])->run();
        } catch (ExceptionInterface $error) {
            throw new McpFailed("Podman does not work: {$error->getMessage()}", previous: $error);
        }
    }

    private static function volume(McpServer $server): string
    {
        return "lah-mcp-{$server->name}";
    }
}
