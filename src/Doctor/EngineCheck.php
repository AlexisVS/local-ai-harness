<?php

declare(strict_types=1);

namespace LocalAiHarness\Doctor;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class EngineCheck implements Check
{
    public function __construct(
        private HttpClientInterface $http,
        private string $engineUrl,
    ) {}

    public function run(): CheckResult
    {
        try {
            $status = $this->http->request('GET', $this->engineUrl . '/health', ['timeout' => 3])->getStatusCode();
        } catch (TransportExceptionInterface) {
            return new CheckResult('Engine', false, "not running at {$this->engineUrl}");
        }

        return match ($status) {
            200 => new CheckResult('Engine', true, "ready at {$this->engineUrl}"),
            503 => new CheckResult('Engine', false, 'loading the model, try again in a moment'),
            default => new CheckResult('Engine', false, "unexpected answer (HTTP {$status}) at {$this->engineUrl}"),
        };
    }
}
