<?php

declare(strict_types=1);

use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Tool\Action;
use LocalAiHarness\Tool\ToolFailed;
use LocalAiHarness\Tool\WriteFile;

function writing(string $project, string $path, string $content): Action
{
    return new WriteFile(new PathGuard($project))->prepare(['path' => $path, 'content' => $content]);
}

it('creates a file only when the action is run', function (string $path, string $content): void {
    $project = tempProject();
    $action = writing($project, $path, $content);
    $before = file_exists("{$project}/{$path}");
    $result = ($action->run)();

    expect($before)
        ->toBeFalse()
        ->and($result)
        ->toBe("Created {$path}")
        ->and(file_get_contents("{$project}/{$path}"))
        ->toBe($content);
})->with([
    'simple' => ['hello.txt', "Bonjour\n"],
    'empty, like touch' => ['empty.txt', ''],
    'in new folders' => ['a/b/c.txt', 'x'],
]);

it('shows the changes before writing', function (): void {
    $project = tempProject();
    file_put_contents("{$project}/list.txt", "milk\nbread\n");
    $action = writing($project, 'list.txt', "milk\nbutter\n");

    expect($action->preview)
        ->toContain("-bread\n")
        ->toContain("+butter\n")
        ->and(($action->run)())
        ->toBe('Changed list.txt')
        ->and(file_get_contents("{$project}/list.txt"))
        ->toBe("milk\nbutter\n");
});

it('keeps the permissions of a file', function (): void {
    $project = tempProject();
    chmod("{$project}/notes.txt", 0o750);
    (writing($project, 'notes.txt', 'new')->run)();
    clearstatcache();

    expect(fileperms("{$project}/notes.txt") & 0o777)->toBe(0o750);
});

it('refuses a path that the model must not write', function (string $path, string $reason): void {
    $project = tempProject();
    symlink('../secret.txt', "{$project}/out");
    symlink('..', "{$project}/up");
    symlink('../new.txt', "{$project}/dangling");

    expect(fn() => writing($project, $path, 'x'))
        ->toThrow(ToolFailed::class, $reason)
        ->and(file_get_contents(dirname($project) . '/secret.txt'))
        ->toBe('TOP SECRET')
        ->and(file_exists(dirname($project) . '/new.txt'))
        ->toBeFalse();
})->with([
    ['../secret.txt',          'outside the project'],
    ['/etc/new.txt',           'outside the project'],
    ['out',                    'outside the project'],
    ['up/new.txt',             'outside the project'],
    ['up/a/b/new.txt',         'outside the project'],
    ['dangling',               'broken link'],
    ['.env',                   'protected'],
    ['.git/hooks/pre-commit',  'protected'],
    ['src/.vscode/tasks.json', 'protected'],
    ['src',                    'Not a file'],
    ['notes.txt/a.txt',        'Not a folder'],
    ['',                       'empty'],
]);

it('refuses to rewrite a file that the model may not have seen whole', function (
    string $content,
    string $reason,
): void {
    $project = tempProject();
    file_put_contents("{$project}/file.txt", $content);

    expect(fn() => writing($project, 'file.txt', 'x'))->toThrow(ToolFailed::class, $reason);
})->with([
    'too many lines' => [str_repeat("a\n", 151), 'too long'],
    'too many characters' => [str_repeat('a', 4001), 'too long'],
    'not text' => ["\x00\xff", 'not a text file'],
    'conversation markers' => ['a <|b', 'markers'],
]);

it('refuses to write what is already there', function (): void {
    writing(tempProject(), 'notes.txt', 'Meeting on May 12.');
})->throws(ToolFailed::class, 'already');

it('writes nothing if the file changed after it was shown', function (): void {
    $project = tempProject();
    $action = writing($project, 'notes.txt', 'from the model');
    file_put_contents("{$project}/notes.txt", 'from the user');

    expect(fn() => ($action->run)())
        ->toThrow(ToolFailed::class, 'changed')
        ->and(file_get_contents("{$project}/notes.txt"))
        ->toBe('from the user');
});

it('writes nothing if a folder became a link after it was shown', function (): void {
    $project = tempProject();
    $action = writing($project, 'later/new.txt', 'x');
    symlink('..', "{$project}/later");

    expect(fn() => ($action->run)())
        ->toThrow(ToolFailed::class)
        ->and(file_exists(dirname($project) . '/new.txt'))
        ->toBeFalse();
});

it('keeps the last line break of a file, which the model often forgets', function (): void {
    $project = tempProject();
    file_put_contents("{$project}/list.txt", "milk\n");
    (writing($project, 'list.txt', "milk\nbread")->run)();

    expect(file_get_contents("{$project}/list.txt"))->toBe("milk\nbread\n");
});
