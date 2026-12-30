<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Statuts internes d'un paiement (D-038) : un paiement non confirmé n'est
 * jamais crédité, la confirmation est la seule transition comptable.
 */
final class PaymentStatus
{
    public const PENDING = 'pending';
    public const CONFIRMED = 'confirmed';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';
    public const ANOMALY = 'anomaly';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::PENDING, self::CONFIRMED, self::FAILED, self::EXPIRED, self::ANOMALY];
    }

    public static function isTerminal(string $status): bool
    {
        return in_array($status, [self::CONFIRMED, self::FAILED, self::EXPIRED, self::ANOMALY], true);
    }
}
