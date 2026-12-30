<?php

declare(strict_types=1);

namespace LocalAiHarness\Web;

final readonly class Page
{
    public function __construct(
        public string $url,
        public string $title,
        public string $text,
    ) {}
}
