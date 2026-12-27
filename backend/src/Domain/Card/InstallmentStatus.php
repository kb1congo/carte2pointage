<?php

declare(strict_types=1);

namespace App\Domain\Card;

final class InstallmentStatus
{
    public const PENDING = 'pending';
    public const PARTIAL = 'partial';
    public const PAID = 'paid';

    private function __construct()
    {
    }

    public static function forAmounts(int $amountDue, int $amountPaid): string
    {
        if ($amountPaid <= 0) {
            return self::PENDING;
        }

        if ($amountPaid >= $amountDue) {
            return self::PAID;
        }

        return self::PARTIAL;
    }
}
