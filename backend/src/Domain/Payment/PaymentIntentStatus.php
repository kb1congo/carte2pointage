<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Cycle de vie d'une demande de paiement auprès du fournisseur.
 * Une intention "submitted" ne signifie pas que le client a payé.
 */
final class PaymentIntentStatus
{
    public const PENDING = 'pending';
    public const SUBMITTED = 'submitted';
    public const CONFIRMED = 'confirmed';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::PENDING, self::SUBMITTED, self::CONFIRMED, self::FAILED, self::EXPIRED];
    }

    /**
     * Statuts pour lesquels une réconciliation auprès du fournisseur est utile.
     *
     * @return list<string>
     */
    public static function reconcilable(): array
    {
        return [self::PENDING, self::SUBMITTED];
    }
}
