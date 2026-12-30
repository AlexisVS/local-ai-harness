<?php

declare(strict_types=1);

namespace LocalAiHarness\Mcp;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessFailed;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpFailed;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Node.js and uv, which run the servers. They are downloaded only when a server needs them. */
final readonly class McpPrograms
{
    /** What runs each kind of server: folder, address and SHA-256 of the archive. */
    private const array PROGRAMS = [
        'npx' => [
            'node-26.10.0',
            'https://nodejs.org/dist/v26.10.0/node-v26.10.0-linux-x64.tar.gz',
            'cb5c9ce9c80d7b8821e3a258543c71b939138cf17c74d5cc44bbe85d6dbc5ad8',
        ],
        'uvx' => [
            'uv-0.14.0',
            'https://github.com/astral-sh/uv/releases/download/0.14.0/uv-x86_64-unknown-linux-gnu.tar.gz',
            '5ef099434875a9c9178db4c6d058b829f9b0619aaf9258ee38dec848acc216b9',
        ],
    ];

    public function __construct(
        private string $tools,
        private ?HttpClientInterface $http = null,
    ) {}

    /** @throws McpFailed */
    public function folder(string $kind): string
    {
        return "{$this->tools}/" . self::program($kind)[0];
    }

    /**
     * Downloads what runs this kind of server, unless it is already there.
     *
     * @throws McpFailed
     */
    public function install(string $kind): void
    {
        [$name, $address, $hash] = self::program($kind);
        $folder = "{$this->tools}/{$name}";
        if (is_dir($folder)) {
            return;
        }

        self::createFolder(dirname($folder));
        $archive = (string) tempnam(sys_get_temp_dir(), 'lah-');
        $new = "{$folder}." . bin2hex(random_bytes(4));
        try {
            $this->download($address, $archive);
            if (hash_file('sha256', $archive) !== $hash) {
                throw new McpFailed("{$address} is not the expected file: nothing was installed.");
            }
            self::createFolder($new);
            self::run(['tar', '-xzf', $archive, '--strip-components=1', '-C', $new]);
            // Another harness may have installed it in the meantime.
            if (!is_dir($folder)) {
                rename($new, $folder);
            }
        } finally {
            self::run(['rm', '-rf', $new]);
            unlink($archive);
        }
    }

    /** @return array{string, string, string} */
    private static function program(string $kind): array
    {
        return self::PROGRAMS[$kind] ?? throw new McpFailed('Unknown kind of server.');
    }

    private function download(string $address, string $file): void
    {
        $http = $this->http ?? HttpClient::create();
        $output = fopen($file, 'wb');
        if ($output === false) {
            throw new McpFailed("Cannot write {$file}");
        }

        try {
            $response = $http->request('GET', $address, ['timeout' => 30]);
            foreach ($http->stream($response) as $chunk) {
                fwrite($output, $chunk->getContent());
            }
        } catch (HttpFailed $error) {
            throw new McpFailed("Cannot download {$address}: {$error->getMessage()}", previous: $error);
        } finally {
            fclose($output);
        }
    }

    private static function createFolder(string $folder): void
    {
        self::run(['mkdir', '-p', $folder]);
    }

    /** @param list<string> $command */
    private static function run(array $command): void
    {
        try {
            new Process($command, timeout: 120)->mustRun();
        } catch (ProcessFailed $error) {
            throw new McpFailed($error->getMessage(), previous: $error);
        }
    }
}
