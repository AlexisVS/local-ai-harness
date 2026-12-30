<?php

declare(strict_types=1);

use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Tool\DeleteFile;
use LocalAiHarness\Tool\ToolFailed;

it('moves a file to the trash, only when the action is run', function (): void {
    $project = tempProject();
    $trash = tempFolder() . '/trash';
    $action = new DeleteFile(new PathGuard($project), $trash)->prepare(['path' => 'notes.txt']);
    $before = file_exists("{$project}/notes.txt");
    $result = ($action->run)();
    $kept = glob("{$trash}/*-notes.txt");

    expect($before)
        ->toBeTrue()
        ->and($result)
        ->toBe('Deleted notes.txt')
        ->and($action->preview)
        ->toContain($trash)
        ->and(file_exists("{$project}/notes.txt"))
        ->toBeFalse()
        ->and($kept)
        ->toHaveCount(1)
        ->and(file_get_contents($kept[0] ?? ''))
        ->toBe('Meeting on May 12.');
});

it('refuses what must not be deleted', function (string $path, string $reason): void {
    $project = tempProject();
    file_put_contents("{$project}/.env", 'KEY=1');
    symlink('notes.txt', "{$project}/link");
    $tool = new DeleteFile(new PathGuard($project), tempFolder() . '/trash');

    expect(fn() => $tool->prepare(['path' => $path]))->toThrow(ToolFailed::class, $reason);
})->with([
    ['../secret.txt', 'outside the project'],
    ['.env',          'protected'],
    ['src',           'Not a file'],
    ['.',             'Not a file'],
    ['missing.txt',   'not found'],
    ['link',          'link'],
]);
