<?php

declare(strict_types=1);

use LocalAiHarness\Engine\ContextFull;
use LocalAiHarness\Engine\Engine;
use LocalAiHarness\Engine\Reply;
use LocalAiHarness\Engine\ToolCall;
use LocalAiHarness\Evaluation\Evaluation;
use LocalAiHarness\Evaluation\Task;
use LocalAiHarness\Evaluation\Tasks;
use LocalAiHarness\Tests\FakeEmbedder;
use LocalAiHarness\Tests\FakeEngine;
use LocalAiHarness\Web\PageFetcher;
use Symfony\Component\HttpClient\Response\MockResponse;

function evaluationFolders(): int
{
    return count((array) glob(sys_get_temp_dir() . '/lah-eval-*'));
}

function proposes(string $tool, array $arguments): Reply
{
    return new Reply('', [new ToolCall('1', $tool, (string) json_encode($arguments))], false);
}

it('checks the files, whatever the model says', function (string $content, bool $passed): void {
    $task = new Task(
        'create',
        ['a'],
        before: ['old.txt' => "old\n"],
        after: ['old.txt' => "old\n", 'new.txt' => "Hi\n"],
    );
    $engine = new FakeEngine(
        proposes('write_file', ['path' => 'new.txt', 'content' => $content]),
        new Reply('Created!', [], false),
    );
    $before = evaluationFolders();
    $trial = new Evaluation($engine)->try($task, 'a');

    expect($trial->passed)->toBe($passed)->and(evaluationFolders())->toBe($before);
})->with([
    'right' => ["Hi\n", true],
    'last line break forgotten' => ['Hi', true],
    'wrong' => ['Ho', false],
]);

it('fails when the model only pretends, or touches something else', function (array $replies): void {
    $task = new Task('delete', ['a'], before: ['a.txt' => 'a', 'b.txt' => 'b'], after: ['b.txt' => 'b']);

    expect(new Evaluation(new FakeEngine(...$replies))->try($task, 'a')->passed)->toBeFalse();
})->with([
    'pretends' => fn() => [new Reply('Deleted a.txt', [], false)],
    'deletes too much' => fn() => [
        proposes('delete_file', ['path' => 'a.txt']),
        proposes('delete_file', ['path' => 'b.txt']),
        new Reply('Deleted a.txt', [], false),
    ],
]);

it('checks the answer', function (string $answer, bool $passed): void {
    $task = new Task('budget', ['a'], before: [], after: [], answer: '/\b20\b/');

    expect(new Evaluation(new FakeEngine(new Reply($answer, [], false)))->try($task, 'a')->passed)->toBe($passed);
})->with([
    ['The budget is 20 euros.',  true],
    ['The budget is 200 euros.', false],
]);

it('can require a tool, or no tool at all', function (?string $tool, array $replies, bool $passed): void {
    $task = new Task('run', ['a'], before: [], after: [], answer: '/40/', tool: $tool);

    expect(new Evaluation(new FakeEngine(...$replies))->try($task, 'a')->passed)->toBe($passed);
})->with([
    'used' => fn() => [
        'run_command',
        [proposes('run_command', ['command' => 'echo 40']), new Reply('40', [], false)],
        true,
    ],
    'not used' => fn() => ['run_command', [new Reply('40', [], false)], false],
    'none expected' => fn() => [Task::NO_TOOL, [new Reply('40', [], false)], true],
    'one too many' => fn() => [
        Task::NO_TOOL,
        [proposes('list_files', ['path' => '.']), new Reply('40', [], false)],
        false,
    ],
]);

it('counts a conversation that became too long as a failure', function (): void {
    $engine = new class implements Engine {
        public function chat(array $messages, array $tools = [], ?array $schema = null): Reply
        {
            throw new ContextFull('Too long.');
        }
    };
    $trial = new Evaluation($engine)->try(new Task('a', ['a'], before: [], after: []), 'a');

    expect($trial->passed)->toBeFalse()->and($trial->steps)->toContain('Too long.');
});

it('has ten tasks, each asked in five ways', function (): void {
    $tasks = Tasks::all();

    expect($tasks)
        ->toHaveCount(10)
        ->and(array_unique(array_column($tasks, 'name')))
        ->toHaveCount(10);
    foreach ($tasks as $task) {
        expect(array_unique($task->requests))->toHaveCount(5);
    }
});

it('gives the model the same tools as in real use', function (): void {
    $engine = new FakeEngine(
        new Reply('', [new ToolCall('1', 'web_fetch', '{"url":"https://example.com","question":"cat"}')], false),
        new Reply('Done', [], false),
    );
    $web = new PageFetcher(fakeWeb([
        new MockResponse('<p>All about the cat</p>', ['response_headers' => ['content-type' => 'text/html']]),
    ]));
    $task = new Task('a', ['a'], before: [], after: [], tool: 'web_fetch');

    expect(new Evaluation($engine, $web, new FakeEmbedder())->try($task, 'a')->passed)->toBeTrue();
});
