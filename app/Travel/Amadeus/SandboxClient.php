<?php

namespace App\Travel\Amadeus;

use RuntimeException;

final class SandboxClient extends EnterpriseClient
{
    public function __construct(private readonly array $sandboxConfig)
    {
        parent::__construct($sandboxConfig);
    }

    protected function host(): string
    {
        if (($this->sandboxConfig['environment'] ?? 'sandbox') !== 'sandbox') {
            throw new RuntimeException('This Amadeus client supports sandbox testing only.');
        }

        return 'https://test.travel.api.amadeus.com';
    }

    protected function environment(): string
    {
        return 'sandbox';
    }
}
