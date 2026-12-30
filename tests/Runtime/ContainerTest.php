<?php

declare(strict_types=1);

use LocalAiHarness\Runtime\Container;
use LocalAiHarness\Runtime\Network;
use Symfony\Component\Process\Process;

/** @return array{bool, bool} whether a program with Internet access reaches this machine, and has a network */
function reach(string $address): array
{
    $server = stream_socket_server("tcp://{$address}:0");
    if ($server === false) {
        throw new RuntimeException("Cannot listen on {$address}");
    }
    $port = (int) substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1);
    $script = "cat /proc/net/route | grep -c . ; (exec 3<>/dev/tcp/{$address}/{$port}) 2>/dev/null && echo reached";
    $process = new Process(
        new Container()->command('engine', [], ['/usr/bin/bash', '-c', $script], Network::Internet),
        env: Container::environment([]),
        timeout: 20,
    );
    $process->run();
    fclose($server);

    return [str_contains($process->getOutput(), 'reached'), (int) $process->getOutput() > 1];
}

it('keeps the services of this machine away from a program that uses the Internet', function (): void {
    expect(reach('127.0.0.1'))->toBe([false, true]);
    // The address of this machine on its local network, if it has one.
    $socket = stream_socket_client('udp://192.0.2.1:9');
    $address = $socket === false ? '' : (string) strstr((string) stream_socket_get_name($socket, false), ':', true);
    if ($address !== '') {
        expect(reach($address))->toBe([false, true]);
    }
})->skip(!is_writable('/dev/net/tun'), 'needs /dev/net/tun');

it('closes the local network', function (): void {
    $process = new Process(
        new Container()->command('engine', [], ['/usr/bin/cat', '/proc/net/route'], Network::Internet),
        env: Container::environment([]),
        timeout: 20,
    );
    $process->mustRun();

    // 10.0.0.0, 172.16.0.0 and 192.168.0.0, refused (flag 0x200).
    expect($process->getOutput())
        ->toMatch('/\*\s+0000000A\s+00000000\s+02/')
        ->toMatch('/\*\s+000010AC\s+00000000\s+02/')
        ->toMatch('/\*\s+0000A8C0\s+00000000\s+02/');
})->skip(!is_writable('/dev/net/tun'), 'needs /dev/net/tun');
