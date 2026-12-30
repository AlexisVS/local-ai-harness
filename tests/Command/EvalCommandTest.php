<?php

declare(strict_types=1);

use LocalAiHarness\Command\EngineLauncher;
use LocalAiHarness\Command\EvalCommand;
use LocalAiHarness\Engine\Reply;
use LocalAiHarness\Evaluation\Evaluation;
use LocalAiHarness\Evaluation\Task;
use LocalAiHarness\Tests\FakeEngine;
use LocalAiHarness\Tests\FakeEngineRunner;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

function evaluate(array $arguments, string ...$answers): CommandTester
{
    $engine = new FakeEngine(...array_map(static fn(string $answer): Reply => new Reply($answer, [], false), $answers));
    $tasks = [
        new Task('Capital', ['Capital?', 'Capitale ?'], before: [], after: [], answer: '/Paris/'),
        new Task('Sum', ['1+1?'], before: [], after: [], answer: '/2/'),
    ];
    $tester = new CommandTester(
        new EvalCommand(new Evaluation($engine), new EngineLauncher(new FakeEngineRunner()), $tasks),
    );
    $tester->execute($arguments, ['capture_stderr_separately' => true, 'interactive' => false]);

    return $tester;
}

it('prints a table, and every failure with its request', function (): void {
    $tester = evaluate([], 'Paris', 'Lyon', '2');

    expect($tester->getStatusCode())
        ->toBe(0)
        ->and($tester->getDisplay())
        ->toMatch('/\| Capital \| 1\/2 \| \d+ s \|/')
        ->toMatch('/\| Sum \| 1\/1 \| \d+ s \|/')
        ->toContain('**2/3**')
        ->toContain('Capitale ?')
        ->toContain('Lyon')
        ->not->toContain('Capital?');
});

it('can run one task', function (): void {
    expect(evaluate(['task' => 'sum'], '2')->getDisplay())->toContain('**1/1**');
});

it('refuses an unknown task', function (): void {
    $tester = evaluate(['task' => 'nothing']);

    expect($tester->getStatusCode())->toBe(1)->and($tester->getErrorOutput())->toContain('Capital, Sum');
});

it('can also show what passed, to check the checks', function (): void {
    $task = new Task('Capital', ['Capital?'], before: [], after: [], answer: '/Paris/');
    $evaluation = new Evaluation(new FakeEngine(new Reply('Paris', [], false)));
    $tester = new CommandTester(new EvalCommand($evaluation, new EngineLauncher(new FakeEngineRunner()), [$task]));
    $tester->execute([], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]);

    expect($tester->getDisplay())->toContain('passed: Capital?');
});
