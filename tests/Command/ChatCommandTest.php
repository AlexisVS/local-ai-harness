<?php

declare(strict_types=1);

use LocalAiHarness\Command\AgentFactory;
use LocalAiHarness\Command\ChatCommand;
use LocalAiHarness\Command\EngineLauncher;
use LocalAiHarness\Engine\ContextFull;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\Reply;
use LocalAiHarness\Tests\FakeEngine;
use LocalAiHarness\Tests\FakeEngineRunner;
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
