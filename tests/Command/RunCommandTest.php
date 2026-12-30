<?php

declare(strict_types=1);

use LocalAiHarness\Command\RunCommand;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\EngineFailed;
use LocalAiHarness\Engine\Reply;
use LocalAiHarness\Engine\ToolCall;
use LocalAiHarness\Tests\FakeEngine;
use Symfony\Component\Console\Tester\CommandTester;

/** @param array<string, mixed> $input */
function runCommand(Engine $engine, array $input = []): CommandTester
{
    $tester = new CommandTester(new RunCommand($engine));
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
