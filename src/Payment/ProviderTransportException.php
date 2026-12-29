<?php
declare(strict_types=1);

namespace HarkAngel\Payment;

use RuntimeException;

final class ProviderTransportException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $outcomeUnknown)
    {
        parent::__construct($message);
    }
}
