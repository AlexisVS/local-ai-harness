<?php

declare(strict_types=1);

namespace LocalAiHarness\Policy;

enum Decision
{
    case Allow;
    case Ask;
    case Deny;
}
