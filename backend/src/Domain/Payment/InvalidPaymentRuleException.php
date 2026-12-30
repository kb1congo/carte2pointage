<?php

declare(strict_types=1);

namespace App\Domain\Payment;

final class InvalidPaymentRuleException extends \DomainException
{
    public function __construct(
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
