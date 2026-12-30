<?php

declare(strict_types=1);

namespace LocalAiHarness\Doctor;

interface Check
{
    public function run(): CheckResult;
}
