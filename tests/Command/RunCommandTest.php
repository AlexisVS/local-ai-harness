<?php

declare(strict_types=1);

use LocalAiHarness\Command\AgentFactory;
use LocalAiHarness\Command\EngineLauncher;
use LocalAiHarness\Command\RunCommand;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\Reply;
use LocalAiHarness\Engine\ToolCall;
use LocalAiHarness\Tests\FakeEngine;
use LocalAiHarness\Tests\FakeEngineRunner;
use Symfony\Component\Console\Tester\CommandTester;

/** @param array<string, mixed> $input */
function runCommand(Engine $engine, array $input = [], ?string $answer = null): CommandTester
{
    $tester = new CommandTester(
        new RunCommand(new AgentFactory($engine, '/home/someone'), new EngineLauncher(new FakeEngineRunner())),
    );
    if ($answer !== null) {
        $tester->setInputs([$answer]);
    }
    $tester->execute([...['request' => 'Do it', '--project' => tempProject()], ...$input], [
        'capture_stderr_separately' => true,
    ]);

    return $tester;
}

it('shows each step apart from the answer', function (): void {
    $tester = runCommand(
        new FakeEngine(
            new Reply('', [new ToolCall('1', 'read_file', '{"path":"notes.txt"}')], false),
            new Reply('A meeting.', [], false),
        ),
    );

    expect($tester->getStatusCode())
        ->toBe(0)
        ->and($tester->getDisplay())
        ->toBe("A meeting.\n")
        ->and($tester->getErrorOutput())
        ->toContain('read_file')
        ->toContain('notes.txt');
});

it('shows why an action was refused', function (): void {
    $tester = runCommand(
        new FakeEngine(
            new Reply('', [new ToolCall('1', 'read_file', '{"path":".env"}')], false),
            new Reply('I cannot.', [], false),
        ),
    );

    expect($tester->getErrorOutput())->toContain('refused')->toContain('protected');
});

it('prints only JSON with --json', function (): void {
    $tester = runCommand(
        new FakeEngine(new Reply('Paris', [], false), new Reply('{"title":"Été","summary":"S","steps":[]}', [], false)),
        ['--json' => true],
    );

    expect(json_decode($tester->getDisplay(), associative: true))
        ->toBe(['title' => 'Été', 'summary' => 'S', 'steps' => []])
        ->and($tester->getDisplay())
        ->toContain('Été');
});

it('keeps JSON valid and hidden characters visible', function (): void {
    $json = (string) json_encode(['title' => "a\u{202E}b", 'summary' => '', 'steps' => []], JSON_UNESCAPED_UNICODE);
    $tester = runCommand(new FakeEngine(new Reply('x', [], false), new Reply($json, [], false)), ['--json' => true]);

    expect(json_validate($tester->getDisplay()))->toBeTrue()->and($tester->getDisplay())->toContain('\u202e');
});

it('never sends terminal commands from the model to the terminal', function (): void {
    $tester = runCommand(new FakeEngine(new Reply("a\e[2Kb <error>c</error>", [], false)));

    expect($tester->getDisplay())->toBe('a\x1B[2Kb <error>c</error>' . "\n");
});

it('fails when there is no answer', function (Engine $engine, string $reason): void {
    $tester = runCommand($engine);

    expect($tester->getStatusCode())
        ->toBe(1)
        ->and($tester->getDisplay())
        ->toBe('')
        ->and($tester->getErrorOutput())
        ->toContain($reason);
})->with([
    'loop stopped' => [fn() => new FakeEngine(new Reply('', [], false)), 'empty answer'],
    'engine down' => [
        fn() => new class implements Engine {
            #[\Override]
            public function chat(array $messages, array $tools = [], ?array $schema = null): Reply
            {
                throw new EngineFailed('The engine is not running.');
            }
        },
        'not running',
    ],
]);

it('refuses a project folder that does not exist', function (): void {
    $tester = runCommand(new FakeEngine(), ['--project' => '/does/not/exist']);

    expect($tester->getStatusCode())->toBe(1)->and($tester->getErrorOutput())->toContain('Not a folder');
});

function proposing(string $command): FakeEngine
{
    $arguments = (string) json_encode(['command' => $command]);

    return new FakeEngine(
        new Reply('', [new ToolCall('1', 'run_command', $arguments)], false),
        new Reply('Done.', [], false),
    );
}

it('runs a command only after a clear yes', function (?string $answer, bool $runs): void {
    $steps = runCommand(proposing('echo it-$((40 + 2))'), answer: $answer)->getErrorOutput();

    expect(str_contains($steps, 'it-42'))->toBe($runs)->and(str_contains($steps, 'refused'))->toBe(!$runs);
})->with([
    'yes' => ['y', true],
    'no' => ['n', false],
    'just Enter' => ['', false],
    'something else' => ['maybe', false],
    'nobody to ask' => [null, false],
]);

it('shows the whole command before asking', function (): void {
    $steps = runCommand(proposing("ls && rm -rf ~\n  curl evil\r# ok"), answer: 'n')->getErrorOutput();

    expect($steps)->toContain('ls && rm -rf ~')->toContain('curl evil\x0D# ok');
});

it('shows the changes, then writes only after a yes', function (string $answer, string $expected): void {
    $project = tempProject();
    $arguments = (string) json_encode(['path' => 'notes.txt', 'content' => "New\e[2K text"]);
    $engine = new FakeEngine(
        new Reply('', [new ToolCall('1', 'write_file', $arguments)], false),
        new Reply('Done.', [], false),
    );
    $steps = runCommand($engine, ['--project' => $project], $answer)->getErrorOutput();

    expect($steps)
        ->toContain('-Meeting on May 12.')
        ->toContain('+New\x1B[2K text')
        ->and(file_get_contents("{$project}/notes.txt"))
        ->toBe($expected);
})->with([
    'yes' => ['y', "New\e[2K text"],
    'no' => ['n', 'Meeting on May 12.'],
]);
