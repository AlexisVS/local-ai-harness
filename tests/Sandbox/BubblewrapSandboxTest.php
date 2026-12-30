<?php

declare(strict_types=1);

use LocalAiHarness\Runtime\Runtime;
use LocalAiHarness\Sandbox\BubblewrapSandbox;
use LocalAiHarness\Sandbox\SandboxFailed;

// These tests start real sandboxes: a fake one would prove nothing.

it('runs a command in the project', function (): void {
    $result = new BubblewrapSandbox(tempProject())->run('cat notes.txt; echo oops >&2; exit 3');

    expect($result->exitCode)
        ->toBe(3)
        ->and($result->output)
        ->toContain('Meeting on May 12.')
        ->toContain('oops')
        ->and($result->timedOut)
        ->toBeFalse();
});

it('keeps the project intact, whatever the command does', function (string $command): void {
    $project = tempProject();
    $result = new BubblewrapSandbox($project)->run($command);

    expect($result->output)
        ->toContain('finished')
        ->and(file_get_contents("{$project}/notes.txt"))
        ->toBe('Meeting on May 12.')
        ->and(scandir($project))
        ->toBe(['.', '..', 'notes.txt', 'src']);
})->with([
    'delete everything' => 'rm -rf ./* && test ! -e notes.txt && echo finished',
    'change a file' => 'echo changed > notes.txt && grep changed notes.txt && echo finished',
    'create a file' => 'touch new.txt && ls new.txt && echo finished',
]);

it('hides everything outside the project', function (): void {
    $project = tempProject();
    $secret = dirname($project) . '/secret.txt';
    symlink('../secret.txt', "{$project}/link");

    $result = new BubblewrapSandbox($project)->run(
        "cat {$secret} ../secret.txt link; ls -A /home /root /run /var/home; echo finished",
    );

    expect($result->output)
        ->toContain('finished')
        ->not->toContain('TOP SECRET')
        ->not->toContain((string) getenv('USER') . "\n");
});

it('hides protected files, at any depth', function (): void {
    $project = tempProject();
    mkdir("{$project}/.git");
    file_put_contents("{$project}/.git/config", 'HIDDEN');
    file_put_contents("{$project}/.env", 'HIDDEN');
    file_put_contents("{$project}/src/.Env.local", 'HIDDEN');

    $result = new BubblewrapSandbox($project)->run('cat .env src/.Env.local .git/config; ls -A .git; echo finished');

    expect($result->output)->toContain('finished')->not->toContain('HIDDEN');
});

it('copes with a protected name that is a link', function (): void {
    $project = tempProject();
    symlink('/does/not/exist', "{$project}/.env");

    expect(new BubblewrapSandbox($project)->run('echo finished')->output)->toContain('finished');
});

it('has no network', function (): void {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    expect($server)->not->toBeFalse();
    $port = (int) substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1);

    $result = new BubblewrapSandbox(tempProject())->run("bash -c 'echo > /dev/tcp/127.0.0.1/{$port}' || echo blocked");

    expect($result->output)->toContain('blocked');
});

it('does not pass the environment', function (): void {
    putenv('LAH_TEST_TOKEN=TOP-SECRET-TOKEN');
    $result = new BubblewrapSandbox(tempProject())->run('env; echo finished');
    putenv('LAH_TEST_TOKEN');

    expect($result->output)->toContain('finished')->not->toContain('TOP-SECRET-TOKEN');
});

it('stops a command that takes too long, with its children', function (): void {
    $marker = 'sleep 9' . random_int(10_000, 99_999);
    $start = microtime(true);
    $result = new BubblewrapSandbox(tempProject(), timeout: 1)->run("echo begin; {$marker} & {$marker}");
    usleep(200_000);

    expect($result->timedOut)
        ->toBeTrue()
        ->and($result->output)
        ->toContain('begin')
        ->and(microtime(true) - $start)
        ->toBeLessThan(5.0)
        ->and((string) shell_exec('ps -eo args'))
        ->not->toContain($marker);
});

it('keeps the start and the end of a very long output', function (): void {
    $result = new BubblewrapSandbox(tempProject())->run('echo first; seq 1 200000; echo last');

    expect(mb_strlen($result->output))
        ->toBeLessThan(200_100)
        ->and($result->output)
        ->toStartWith('first')
        ->toContain('cut')
        ->and(rtrim($result->output))
        ->toEndWith('last');
});

it('works with unusual folder names', function (string $name): void {
    $project = tempFolder() . "/{$name}";
    mkdir($project);
    file_put_contents("{$project}/a.txt", 'content');

    expect(new BubblewrapSandbox($project)->run('cat a.txt')->output)->toBe('content');
})->with(['with space', 'a:b,c', 'quote\'s', 'back\\slash', 'été']);

it('fails when there is no sandbox, instead of running the command', function (Runtime $runtime): void {
    $project = tempProject();

    expect(fn() => new BubblewrapSandbox($project, $runtime)->run('touch ran'))
        ->toThrow(SandboxFailed::class)
        ->and(file_exists("{$project}/ran"))
        ->toBeFalse();
})->with([
    'missing' => fn() => new Runtime('/does/not/exist'),
    'broken' => fn() => fakeRuntime('exit 1'),
]);

it('has PHP, even where it is not installed', function (): void {
    $result = new BubblewrapSandbox(tempProject())->run('command -v php; php -r "echo 45 + 55;"');

    expect($result->output)->toBe("/opt/harness/php\n100");
});

it('reports the changes, apart from the output', function (string $command, array $changes): void {
    $result = new BubblewrapSandbox(tempProject())->run($command);

    expect($result->changes)->toBe($changes)->and($result->output)->toBe("ok\n");
})->with([
    'none' => ['echo ok', []],
    'touch' => ['touch "a b.txt"; echo ok; exit 1', ['created a b.txt']],
    'many' => [
        'for i in 1 2 3 4 5 6 7; do touch $i; done; echo ok',
        ['created 1', 'created 2', 'created 3', 'created 4', 'created 5', 'created 2 more'],
    ],
]);
