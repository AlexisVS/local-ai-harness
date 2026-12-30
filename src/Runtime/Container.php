<?php

declare(strict_types=1);

namespace LocalAiHarness\Runtime;

/** Runs a program that sees its own system files instead of those of the user. */
final readonly class Container
{
    public function __construct(
        public Runtime $runtime = new Runtime(),
    ) {}

    /**
     * @param string $system folder of the runtime that becomes the root of the program: "engine" or "search"
     * @param list<string> $options more options for bubblewrap, such as the folders to share
     * @param list<string> $program
     *
     * @return list<string>
     */
    public function command(string $system, array $options, array $program, Network $network = Network::None): array
    {
        return [
            ...($network === Network::Internet ? $this->internet() : []),
            $this->runtime->sandbox(),
            // New namespaces for everything: files, processes, users, and a network with nothing in it...
            ...['--unshare-user', '--unshare-all', '--disable-userns'],
            // ...or the one that internet() prepared, which is not the network of this machine.
            ...($network === Network::None ? [] : ['--share-net']),
            // Nothing stays behind when the harness stops, even if it crashes.
            '--die-with-parent',
            '--new-session',
            ...['--cap-drop', 'ALL'],
            ...['--ro-bind', "{$this->runtime->folder}/{$system}", '/'],
            ...['--proc', '/proc', '--dev', '/dev', '--tmpfs', '/tmp', '--chdir', '/tmp'],
            ...$options,
            '--',
            ...$program,
        ];
    }

    /** Some containers do not have what a separate network needs. */
    public static function canUseInternet(): bool
    {
        return is_writable('/dev/net/tun');
    }

    /**
     * Gives a separate network that reaches the Internet, but not this machine nor the local network.
     *
     * @return list<string>
     */
    private function internet(): array
    {
        $bin = "{$this->runtime->folder}/bin";

        return [
            "{$bin}/die-with-parent",
            "{$bin}/pasta",
            ...['--quiet', '--ipv4-only', '--config-net'],
            // Addresses made for examples, so that they never hide a real one.
            ...['--address', '192.0.2.2', '--netmask', '24', '--gateway', '192.0.2.1'],
            // The runtime names this address in etc/resolv.conf. pasta sends the questions to the DNS of this machine.
            ...['--dns-forward', '192.0.2.53'],
            // No way to the services of this machine, in either direction.
            ...['--no-map-gw', '--map-guest-addr', 'none'],
            ...['--tcp-ports', 'none', '--udp-ports', 'none', '--tcp-ns', 'none', '--udp-ns', 'none'],
            '--',
            // Then no way to the local network.
            "{$bin}/public-only",
        ];
    }

    /**
     * The variables of the user often hold passwords and tokens: only the given ones are passed.
     * They are not in the command, where every user of the machine could read them.
     *
     * @param array<string, string> $variables
     *
     * @return array<string, string|false> for Process, where false removes a variable
     */
    public static function environment(array $variables): array
    {
        return [
            ...array_fill_keys(array_keys(getenv()), false),
            'PATH' => '/usr/local/bin:/usr/bin:/bin',
            'HOME' => '/tmp',
            'LANG' => 'C.UTF-8',
            ...$variables,
        ];
    }
}
