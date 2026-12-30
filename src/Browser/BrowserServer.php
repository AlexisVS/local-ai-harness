<?php

declare(strict_types=1);

namespace LocalAiHarness\Browser;

use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\EngineRunner;
use LocalAiHarness\Runtime\Network;
use LocalAiHarness\Runtime\Service;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The web page. FrankenPHP serves it, and Mercure, which is part of FrankenPHP, sends it each step.
 *
 * The model can act through this page, so it only answers to the browser that opened the secret address: not to
 * the other sites open in that browser, nor to the other users of the machine.
 */
final class BrowserServer implements EngineRunner
{
    private const string CONFIGURATION = <<<'CADDY'
        {
            admin off
            auto_https off
            persist_config off
            skip_install_trust
            log {
                level ERROR
            }
        }

        {$HARNESS_ORIGIN} {
            bind 127.0.0.1 unix//session/http.sock
            root /web
            header {
                Content-Security-Policy "default-src 'none'; connect-src 'self'; script-src 'self'; style-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'"
                Cross-Origin-Opener-Policy same-origin
                Cross-Origin-Resource-Policy same-origin
                Referrer-Policy no-referrer
                X-Content-Type-Options nosniff
                Cache-Control no-store
                -Server
            }
            mercure {
                # Keeps the steps, to show them again when the page is reloaded.
                transport bolt {
                    path /session/steps.db
                }
                issuer {$HARNESS_ORIGIN} {
                    publisher {
                        jwt {env.HARNESS_KEY}
                    }
                    subscriber {
                        jwt {env.HARNESS_KEY}
                    }
                }
                resource_identifier {$HARNESS_ORIGIN}
                cookie_name harness_steps
            }
            php_server
        }
        CADDY;

    /** Longer than any session: 30 days. The key changes at each start anyway. */
    private const int PASS_LIFETIME = 2_592_000;

    /** The page and the cookies belong to this address, that no other program shares. */
    public readonly string $origin;

    private readonly string $token;
    private readonly string $key;
    private readonly HttpClientInterface $http;

    /** @var resource|null where the page leaves its messages */
    private mixed $inbox = null;

    private int $count = 0;

    /** @param string $pages folder of the page */
    public function __construct(
        private readonly Service $service,
        private readonly string $pages = __DIR__ . '/../../web',
        int $port = 0,
    ) {
        $this->origin =
            'http://harness-' . bin2hex(random_bytes(4)) . '.localhost:' . ($port === 0 ? self::freePort() : $port);
        $this->token = bin2hex(random_bytes(24));
        $this->key = bin2hex(random_bytes(32));
        $this->http = $service->client();
    }

    /** The secret address to open. */
    public function address(): string
    {
        return "{$this->origin}/?token={$this->token}";
    }

    #[\Override]
    public function isReady(): bool
    {
        if (!file_exists($this->service->socket)) {
            return false;
        }

        try {
            return $this->http->request('GET', $this->origin, ['timeout' => 3])->getStatusCode() === 403;
        } catch (ExceptionInterface) {
            return false;
        }
    }

    #[\Override]
    public function start(): void
    {
        $runtime = $this->service->container->runtime->folder;
        $this->service->start(
            $this->service->container->command(
                'engine',
                [
                    ...['--ro-bind', "{$runtime}/bin", '/opt'],
                    ...['--ro-bind', (string) realpath($this->pages), '/web'],
                    ...['--bind', $this->service->folder, '/session'],
                ],
                ['/opt/frankenphp', 'run', '--config', '/session/Caddyfile', '--adapter', 'caddyfile'],
                Network::Machine,
            ),
            [
                'HARNESS_ORIGIN' => $this->origin,
                'HARNESS_TOKEN' => $this->token,
                'HARNESS_KEY' => $this->key,
                'HARNESS_READER' => $this->pass('subscribe'),
            ],
            ['Caddyfile' => self::CONFIGURATION],
            $this->isReady(...),
        );

        $inbox = stream_socket_server("unix://{$this->service->folder}/inbox.sock");
        if ($inbox === false) {
            $this->stop();

            throw new EngineFailed('The web page cannot send its messages.');
        }
        $this->inbox = $inbox;
    }

    #[\Override]
    public function stop(): void
    {
        if ($this->inbox !== null) {
            fclose($this->inbox);
            $this->inbox = null;
        }
        $this->service->stop();
    }

    /**
     * Sends a step to the page.
     *
     * @param array<string, mixed> $step
     *
     * @throws EngineFailed
     */
    public function publish(string $type, array $step = []): void
    {
        try {
            $this->http->request('POST', "{$this->origin}/.well-known/mercure", [
                'auth_bearer' => $this->pass('publish'),
                'body' => [
                    'topic' => 'harness',
                    'private' => 'on',
                    // The number lets the page ignore a step that it already has.
                    'data' => json_encode(
                        ['number' => ++$this->count, 'type' => $type, ...$step],
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
                    ),
                ],
                'timeout' => 10,
            ])->getContent();
        } catch (ExceptionInterface $error) {
            throw new EngineFailed("The web page stopped: {$error->getMessage()}", previous: $error);
        }
    }

    /**
     * Waits for the next message of the page, which web/index.php has already checked.
     *
     * @return array<string, mixed>
     *
     * @throws EngineFailed
     */
    public function next(): array
    {
        while ($this->inbox !== null) {
            $read = [$this->inbox];
            $write = null;
            $except = null;
            // Short waits, so that Ctrl+C works. PHP warns when a signal interrupts one: that is not a problem.
            set_error_handler(static fn(): bool => true);
            try {
                $ready = stream_select($read, $write, $except, 1);
                $connection = $ready === 1 ? stream_socket_accept($this->inbox, 1) : false;
            } finally {
                restore_error_handler();
            }
            if ($connection === false) {
                continue;
            }

            stream_set_timeout($connection, 2);
            $message = json_decode((string) stream_get_contents($connection), associative: true);
            fclose($connection);
            if (is_array($message)) {
                return array_combine(array_map(strval(...), array_keys($message)), $message);
            }
        }

        throw new EngineFailed('The web page is not running.');
    }

    /** A signed token (JWT) that allows to read or to send the steps, in the format that Mercure expects. */
    private function pass(string $right): string
    {
        $encode = static fn(string $text): string => rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
        $claims = [
            ...array_fill_keys(['iss', 'aud', 'sub', 'client_id'], $this->origin),
            'iat' => time(),
            'exp' => time() + self::PASS_LIFETIME,
            'jti' => bin2hex(random_bytes(8)),
            'authorization_details' => [[
                'type' => 'https://mercure.rocks/authorization-detail',
                'actions' => [$right],
                'topics' => [['match' => 'harness']],
            ]],
        ];
        $content = $encode('{"alg":"HS256","typ":"at+jwt"}') . '.' . $encode(json_encode($claims, JSON_THROW_ON_ERROR));

        return $content . '.' . $encode(hash_hmac('sha256', $content, $this->key, binary: true));
    }

    private static function freePort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $name = $server === false ? '' : (string) stream_socket_get_name($server, false);

        return (int) substr((string) strrchr($name, ':'), 1);
    }
}
