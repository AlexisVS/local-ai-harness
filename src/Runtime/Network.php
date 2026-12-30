<?php

declare(strict_types=1);

namespace LocalAiHarness\Runtime;

/** What a program can reach. */
enum Network
{
    case None;
    /** The Internet, but not this machine nor the local network. */
    case Internet;
    /** The network of this machine, only for the web page of the harness. */
    case Machine;
}
