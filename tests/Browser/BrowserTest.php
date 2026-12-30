<?php

declare(strict_types=1);

use LocalAiHarness\Agent\Event\ToolFinished;
use LocalAiHarness\Agent\Event\ToolProposed;
use LocalAiHarness\Browser\BrowserServer;
use LocalAiHarness\Browser\BrowserUi;
use LocalAiHarness\Command\AgentFactory;
use LocalAiHarness\Command\EngineLauncher;
use LocalAiHarness\Command\WebCommand;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\Reply;
use LocalAiHarness\Runtime\Container;
use LocalAiHarness\Runtime\Service;
use LocalAiHarness\Tool\Action;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\CurlHttpClient;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** The real server, shared by the tests of this file. */
function webServer(bool $stop = false): BrowserServer
{
    static $server = null;
    if ($server === null) {
        $server = new BrowserServer(new Service(new Container(), 'web'));
        $server->start();
    }
    if ($stop) {
        $server->stop();
    }

    return $server;
}

/** @param array<string, mixed> $options */
function visitPage(string $method, string $path, array $options = []): ResponseInterface
{
    $parts = parse_url(webServer()->origin);
    $http = new CurlHttpClient(['max_redirects' => 0, 'no_proxy' => '*', 'resolve' => [$parts['host'] => '127.0.0.1']]);

    return $http->request($method, webServer()->origin . $path, $options);
}

/** The cookies that the browser keeps after opening the secret address. */
function pageCookies(): string
{
    $response = visitPage('GET', substr(webServer()->address(), strlen(webServer()->origin)));
    expect($response->getStatusCode())->toBe(303);
    $cookies = $response->getHeaders(false)['set-cookie'];
    foreach ($cookies as $cookie) {
        expect(strtolower($cookie))->toContain('httponly')->toContain('samesite=strict');
    }

    return implode('; ', array_map(static fn(string $cookie): string => explode(';', $cookie)[0], $cookies));
}

/** @param array<string, string> $headers */
function postMessage(mixed $message, array $headers = []): int
{
    return visitPage('POST', '/message', [
        'json' => $message,
        'headers' => ['Cookie' => pageCookies(), 'Origin' => webServer()->origin, ...$headers],
    ])->getStatusCode();
}

/** @return list<array<string, mixed>> everything published so far */
function published(): array
{
    $response = visitPage('GET', '/.well-known/mercure?match=harness&last_event_id=earliest', [
        'headers' => ['Cookie' => pageCookies(), 'Accept' => 'text/event-stream'],
        'timeout' => 0.5,
        'buffer' => false,
    ]);
    $text = '';
    $stream = $response->toStream();
    stream_set_blocking($stream, false);
    $end = microtime(true) + 0.7;
    while (microtime(true) < $end) {
        $text .= (string) fread($stream, 65_536);
        usleep(20_000);
    }
    preg_match_all('/^data: (.+)$/m', $text, $matches);

    return array_map(static fn(string $json): array => json_decode($json, associative: true), $matches[1]);
}

afterAll(fn() => webServer(stop: true));

it('shows nothing without the secret address', function (): void {
    expect(visitPage('GET', '/')->getStatusCode())
        ->toBe(403)
        ->and(visitPage('GET', '/?token=wrong')->getStatusCode())
        ->toBe(403)
        ->and(visitPage('GET', '/', ['headers' => ['Cookie' => pageCookies()]])->getStatusCode())
        ->toBe(200)
        ->and(visitPage('GET', '/.well-known/mercure?match=harness')->getStatusCode())
        ->toBe(401);
});

it('does not answer under another name', function (): void {
    // A site of the Internet can point its own name to 127.0.0.1.
    $response = visitPage('GET', '/', ['headers' => ['Cookie' => pageCookies(), 'Host' => 'evil.example']]);

    expect($response->getContent(false))->not->toContain('<html');
});

it('refuses the requests of other sites', function (array $headers): void {
    expect(postMessage(['type' => 'request', 'text' => 'hello'], $headers))->toBe(403);
})->with([
    'another site' => [['Origin' => 'https://evil.example']],
    'another program of this machine' => [['Origin' => 'http://localhost:3000']],
    'no origin' => [['Origin' => '']],
    'no cookie' => [['Cookie' => '']],
]);

it('refuses what is not a message', function (mixed $message): void {
    expect(postMessage($message))->toBe(400);
})->with([
    'a text' => ['hello'],
    'an unknown type' => [['type' => 'other']],
    'an empty request' => [['type' => 'request', 'text' => ' ']],
    'an answer that is not yes or no' => [['type' => 'decision', 'id' => 'a', 'allowed' => 'yes']],
]);

it('receives a request', function (): void {
    expect(postMessage(['type' => 'request', 'text' => 'Résume notes.txt', 'more' => 1]))
        ->toBe(202)
        ->and(webServer()->next())
        ->toBe(['type' => 'request', 'text' => 'Résume notes.txt']);
});

it('shows the steps, even after a reload', function (): void {
    $ui = new BrowserUi(webServer());
    $ui->show(new ToolProposed('read_file', ['path' => "a\e[2Jb"]));
    $ui->show(new ToolFinished('read_file', 'secret content'));

    $steps = published();
    expect($steps[0]['type'])
        ->toBe('proposed')
        ->and($steps[0]['detail'])
        ->toBe('a\x1B[2Jb')
        ->and(end($steps)['result'])
        ->toBe('14 characters sent to the model');
});

it('does an action only when its own question got a yes', function (bool $allowed): void {
    $ui = new BrowserUi(webServer(), static fn(): string => 'the-id');
    // An old question, something else, then the real answer.
    postMessage(['type' => 'decision', 'id' => 'older', 'allowed' => !$allowed]);
    postMessage(['type' => 'request', 'text' => 'hello']);
    postMessage(['type' => 'decision', 'id' => 'the-id', 'allowed' => $allowed]);

    $action = new Action(static fn(): string => '', 'Run this?', "rm -rf ./*\n");
    expect($ui->approve($action))->toBe($allowed);
    $steps = published();
    expect(array_slice(array_column($steps, 'type'), -2))->toBe(['approval', 'decided']);
})->with([true, false]);

// The last one: it stops the server.
it('answers, starts again, and stops with the page', function (): void {
    foreach ([
        ['type' => 'request', 'text' => 'hello'],
        ['type' => 'forget'],
        ['type' => 'request', 'text' => 'end'],
    ] as $message) {
        postMessage($message);
    }
    $engine = new class implements Engine {
        public array $steps = [];

        #[\Override]
        public function chat(array $messages, array $tools = [], ?array $schema = null): Reply
        {
            if (end($messages)['content'] === 'end') {
                $this->steps = published();
                webServer()->stop();
            }

            return new Reply('Hi <b>you</b>', [], false);
        }
    };
    $command = new WebCommand(new AgentFactory($engine, '/home/someone'), new EngineLauncher(webServer()), webServer());
    $tester = new CommandTester($command);
    $tester->execute(['--project' => tempProject()]);

    expect($tester->getStatusCode())->toBe(1)->and($tester->getDisplay())->toContain('?token=');
    expect(array_slice(array_column($engine->steps, 'type'), -8))->toBe([
        'ready',
        'request',
        'thinking',
        'answer',
        'waiting',
        'forgotten',
        'request',
        'thinking',
    ]);
    expect(array_column($engine->steps, 'text'))->toContain('Hi <b>you</b>');
});
