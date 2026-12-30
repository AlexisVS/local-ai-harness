<?php

declare(strict_types=1);

use LocalAiHarness\Command\AgentFactory;
use LocalAiHarness\Command\ChatCommand;
use LocalAiHarness\Command\EngineLauncher;
use LocalAiHarness\Engine\ContextFull;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\Reply;
use LocalAiHarness\Engine\ToolCall;
use LocalAiHarness\Tests\FakeEmbedder;
use LocalAiHarness\Tests\FakeEngine;
use LocalAiHarness\Tests\FakeEngineRunner;
use LocalAiHarness\Web\PageFetcher;
use LocalAiHarness\Web\SearxngClient;
use Symfony\Component\Console\Tester\CommandTester;

/** @param list<string> $lines what the user types */
function chat(Engine $engine, array $lines, ?FakeEngineRunner $runner = null, ?string $project = null): CommandTester
{
    $launcher = new EngineLauncher($runner ?? new FakeEngineRunner());
    $tester = new CommandTester(new ChatCommand(new AgentFactory($engine, '/home/someone'), $launcher));
    $tester->setInputs($lines);
    $tester->execute(['--project' => $project ?? tempProject()]);

    return $tester;
}

it('answers until the user leaves', function (): void {
    $tester = chat(new FakeEngine(new Reply('One', [], false), new Reply('Two', [], false)), ['a', '', 'b', 'exit']);

    expect($tester->getStatusCode())->toBe(0)->and($tester->getDisplay())->toContain('One')->toContain('Two');
});

it('leaves at the end of the input', function (): void {
    expect(chat(new FakeEngine(new Reply('One', [], false)), ['a'])->getStatusCode())->toBe(0);
});

it('says that the user is talking to an AI', function (): void {
    expect(chat(new FakeEngine(), ['exit'])->getDisplay())->toContain('AI');
});

it('remembers the conversation', function (): void {
    $engine = new FakeEngine(new Reply('Hello Ana', [], false), new Reply('Ana', [], false));
    chat($engine, ['I am Ana', 'Who am I?', 'exit']);

    expect(array_column($engine->received[1], 'content'))->toContain('I am Ana', 'Hello Ana', 'Who am I?');
});

it('starts over when the conversation is too long', function (): void {
    $engine = new class implements Engine {
        public int $calls = 0;

        /** @var list<array<string, mixed>> */
        public array $last = [];

        #[\Override]
        public function chat(array $messages, array $tools = [], ?array $schema = null): Reply
        {
            $this->last = $messages;

            return ++$this->calls === 2 ? throw new ContextFull('Too long.') : new Reply('Fine', [], false);
        }
    };
    $display = chat($engine, ['first', 'second', 'third', 'exit'])->getDisplay();

    expect($display)
        ->toContain('new conversation')
        ->and(array_column($engine->last, 'content'))
        ->toContain('third')
        ->not->toContain('first');
});

it('starts the engine when it is stopped', function (): void {
    $runner = new FakeEngineRunner(ready: false);
    chat(new FakeEngine(), ['exit'], $runner);

    expect($runner->done)->toBe(['start', 'stop']);
});

it('leaves an engine that was already running alone', function (): void {
    $runner = new FakeEngineRunner();
    chat(new FakeEngine(), ['exit'], $runner);

    expect($runner->done)->toBe([]);
});

it('asks before a big download', function (string $answer, array $expected): void {
    $runner = new FakeEngineRunner(ready: false, downloaded: false);
    chat(new FakeEngine(), [$answer, 'exit'], $runner);

    expect($runner->done)->toBe($expected);
})->with([
    'no' => ['n', []],
    'yes' => ['y', ['start', 'stop']],
]);

it('refuses to work on a whole home folder', function (string $project): void {
    $factory = new AgentFactory(new FakeEngine(), '/usr/share');
    $runner = new FakeEngineRunner(ready: false);
    $tester = new CommandTester(new ChatCommand($factory, new EngineLauncher($runner)));
    $tester->setInputs(['exit']);

    expect($tester->execute(['--project' => $project]))
        ->toBe(1)
        ->and($tester->getDisplay())
        ->toContain('too broad')
        ->and($runner->done)
        ->toBe([]);
})->with(['/usr/share', '/usr', '/']);

it('starts only what is missing, and stops only that', function (): void {
    $running = new FakeEngineRunner();
    $stopped = new FakeEngineRunner(ready: false);
    $launcher = new EngineLauncher($running, $stopped);
    $tester = new CommandTester(new ChatCommand(new AgentFactory(new FakeEngine(), '/home/someone'), $launcher));
    $tester->setInputs(['exit']);
    $tester->execute(['--project' => tempProject()]);

    expect($running->done)->toBe([])->and($stopped->done)->toBe(['start', 'stop']);
});

it('offers the web only when it is available, and the search only when there is something to search', function (): void {
    $engine = new class implements Engine {
        /** @var list<string> */
        public array $tools = [];

        #[\Override]
        public function chat(array $messages, array $tools = [], ?array $schema = null): Reply
        {
            $this->tools = array_map(static fn(array $tool): string => $tool['function']['name'], $tools);

            return new Reply('Hi', [], false);
        }
    };
    $ask = static function (AgentFactory $agents) use ($engine): array {
        $agents->create(tempProject(), static fn(): bool => false, static fn(): null => null)->run('Hello');

        return $engine->tools;
    };
    $pages = new PageFetcher(fakeWeb([]));

    expect(array_intersect(
        ['web_fetch', 'search_context'],
        $ask(new AgentFactory($engine, '/home/someone')),
    ))->toBe([]);
    expect($ask(new AgentFactory($engine, '/home/someone', $pages)))
        ->toContain('web_fetch')
        ->not->toContain('search_context');
    $search = new SearxngClient(fakeWeb([]), 'http://127.0.0.1:9933');
    expect($ask(new AgentFactory($engine, '/home/someone', $pages)))->not->toContain('web_search');
    expect($ask(new AgentFactory($engine, '/home/someone', $pages, search: $search)))->toContain('web_search');
    expect($ask(new AgentFactory($engine, '/home/someone', $pages, new FakeEmbedder())))
        ->toContain('web_fetch')
        ->not->toContain('search_context');
});

it('gives the part of a long file that the request is about', function (): void {
    $project = tempProject();
    $text = str_repeat("a cat\n", 1000) . "the budget is 20\n" . str_repeat("a cat\n", 1000);
    file_put_contents("{$project}/long.txt", $text);
    $engine = new FakeEngine(
        new Reply('', [new ToolCall('1', 'read_file', '{"path": "long.txt"}')], false),
        new Reply('20', [], false),
    );
    new AgentFactory($engine, '/home/someone', embedder: new FakeEmbedder())->create(
        $project,
        static fn(): bool => false,
        static fn(): null => null,
    )->run('Read long.txt: what is the budget?');

    expect((string) json_encode($engine->received[1]))->toContain('the budget is 20');
});

it('offers the search once something has been kept', function (): void {
    $project = tempProject();
    file_put_contents("{$project}/long.txt", str_repeat("a cat\n", 2000));
    $engine = new class implements Engine {
        /** @var list<list<string>> */
        public array $tools = [];

        #[\Override]
        public function chat(array $messages, array $tools = [], ?array $schema = null): Reply
        {
            $this->tools[] = array_map(static fn(array $tool): string => $tool['function']['name'], $tools);

            return (
                count($this->tools) === 1
                    ? new Reply('', [new ToolCall('1', 'read_file', '{"path": "long.txt"}')], false)
                    : new Reply('Done', [], false)
            );
        }
    };
    new AgentFactory($engine, '/home/someone', embedder: new FakeEmbedder())->create(
        $project,
        static fn(): bool => false,
        static fn(): null => null,
    )->run('Read long.txt');

    expect($engine->tools[0])->not->toContain('search_context')->and($engine->tools[1])->toContain('search_context');
});
