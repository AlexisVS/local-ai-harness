<?php

declare(strict_types=1);

use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Policy\PathRefused;

it('accepts a file of the project', function (string $path, string $expected): void {
    $project = tempProject();

    expect(new PathGuard($project)->resolve($path))->toBe("{$project}/{$expected}");
})->with([
    ['notes.txt',        'notes.txt'],
    ['./src/add.php',    'src/add.php'],
    ['src/../notes.txt', 'notes.txt'],
]);

it('accepts an absolute path inside the project', function (): void {
    $project = tempProject();

    expect(new PathGuard($project)->resolve("{$project}/notes.txt"))->toBe("{$project}/notes.txt");
});

it('refuses a path outside the project', function (string $path): void {
    new PathGuard(tempProject())->resolve($path);
})->with([
    '../secret.txt',
    'src/../../secret.txt',
    '/etc/passwd',
    '../does-not-exist',
])->throws(PathRefused::class, 'outside the project');

it('refuses a neighbour folder whose name starts like the project', function (): void {
    $project = tempProject();
    mkdir("{$project}-old");
    file_put_contents("{$project}-old/file.txt", 'old');

    new PathGuard($project)->resolve('../project-old/file.txt');
})->throws(PathRefused::class, 'outside the project');

it('refuses a symbolic link that leaves the project', function (string $target, string $path): void {
    $project = tempProject();
    symlink($target, "{$project}/link");

    new PathGuard($project)->resolve($path);
})->with([
    'to a file' => ['../secret.txt', 'link'],
    'to a folder' => ['..', 'link/secret.txt'],
])->throws(PathRefused::class, 'outside the project');

it('refuses protected files, even when they do not exist', function (string $path): void {
    new PathGuard(tempProject())->resolve($path);
})->with([
    '.env',
    '.env.local',
    '.ENV',
    'src/.env',
    '.git/config',
    '.git/hooks/pre-commit',
    '.mcp.json',
    '.claude/settings.json',
    '.idea/workspace.xml',
    '.vscode/tasks.json',
    'src/../.env',
])->throws(PathRefused::class, 'protected');

it('refuses a harmless name that links to a protected file', function (): void {
    $project = tempProject();
    file_put_contents("{$project}/.env", 'KEY=1');
    symlink('.env', "{$project}/settings.txt");

    new PathGuard($project)->resolve('settings.txt');
})->throws(PathRefused::class, 'protected');

it('refuses what is not a readable file', function (string $path): void {
    new PathGuard(tempProject())->resolve($path);
})->with(['missing.txt', 'src', '', '.', "notes.txt\0.png"])->throws(PathRefused::class);
