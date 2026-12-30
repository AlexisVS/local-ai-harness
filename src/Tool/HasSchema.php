<?php

declare(strict_types=1);

namespace LocalAiHarness\Tool;

/** A tool whose arguments are not only texts, or not all required. */
interface HasSchema
{
    /** The JSON schema of the arguments. */
    public function schema(): string;
}
