<?php

declare(strict_types=1);

use LocalAiHarness\Policy\PathGuard;
use LocalAiHarness\Tool\ReadFile;
use LocalAiHarness\Tool\ToolFailed;

it('returns the content of a file', function (): void {
    expect(runTool(new ReadFile(new PathGuard(tempProject())), ['path' => 'notes.txt']))->toBe('Meeting on May 12.');
});

it('cuts a long file and says so', function (): void {
    $project = tempProject();
    file_put_contents("{$project}/long.txt", str_repeat('é', 5000));

    $result = runTool(new ReadFile(new PathGuard($project)), ['path' => 'long.txt']);

    expect(mb_substr_count($result, 'é'))->toBe(4000)->and($result)->toContain('cut');
});

it('says when a file is empty', function (): void {
    $project = tempProject();
    touch("{$project}/empty.txt");

    expect(runTool(new ReadFile(new PathGuard($project)), ['path' => 'empty.txt']))->toContain('empty');
});

it('refuses a file that is not text', function (): void {
    $project = tempProject();
    file_put_contents("{$project}/image.png", "\x89PNG\r\n\x1a\n\x00\xff\xfe");

    runTool(new ReadFile(new PathGuard($project)), ['path' => 'image.png']);
})->throws(ToolFailed::class, 'not a text file');
