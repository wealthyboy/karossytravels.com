<?php

namespace App\Services\Zoho;

use RuntimeException;

final class ZohoRequestException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $deliveryUnknown = false)
    {
        parent::__construct($message);
    }
}
