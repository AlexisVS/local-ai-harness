<?php

declare(strict_types=1);

use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Tool\ListFiles;
use LocalAiHarness\Tool\ToolFailed;

function listing(string $project, string $path = '.'): string
{
    return (new ListFiles(new PathGuard($project))->prepare(['path' => $path])->run)();
}

it('lists the files, with their folders', function (): void {
    $project = tempProject();

    expect(listing($project))->toBe("notes.txt\nsrc/\nsrc/add.php")->and(listing($project, 'src'))->toBe('src/add.php');
});

it('does not show protected files, nor look into libraries and links', function (): void {
    $project = tempProject();
    mkdir("{$project}/vendor");
    touch("{$project}/vendor/autoload.php");
    touch("{$project}/.env");
    symlink('..', "{$project}/up");

    expect(listing($project))->toBe("notes.txt\nsrc/\nup\nvendor/\nsrc/add.php");
});

it('says when a folder is empty, and when the list is cut', function (): void {
    $project = tempProject();
    mkdir("{$project}/empty");
    mkdir("{$project}/many");
    array_map(static fn(int $i): bool => touch("{$project}/many/{$i}.txt"), range(1, 250));
    $many = listing($project, 'many');

    expect(listing($project, 'empty'))
        ->toContain('empty')
        ->and($many)
        ->toContain('50 more')
        ->and(substr_count($many, '.txt'))
        ->toBe(200);
});

it('refuses a folder outside the project', function (string $path, string $reason): void {
    $project = tempProject();
    symlink('..', "{$project}/up");

    expect(fn() => listing($project, $path))->toThrow(ToolFailed::class, $reason);
})->with([
    ['..',        'outside the project'],
    ['up',        'outside the project'],
    ['.git',      'protected'],
    ['notes.txt', 'Not a folder'],
    ['missing',   'not found'],
]);
