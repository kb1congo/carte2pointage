<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Motifs de mise en quarantaine d'une confirmation (D-038) : aucune de ces
 * situations ne crédite automatiquement un paiement.
 */
final class PaymentAnomalyReason
{
    public const UNKNOWN_REFERENCE = 'unknown_reference';
    public const AMOUNT_MISMATCH = 'amount_mismatch';
    public const CURRENCY_MISMATCH = 'currency_mismatch';
    public const CARD_NOT_PAYABLE = 'card_not_payable';
    public const CONFLICTING_TRANSACTION = 'conflicting_transaction';
    public const PROVIDER_NOT_FOUND = 'provider_not_found';
    public const INVALID_STATUS = 'invalid_status';
    public const STATUS_INCONSISTENT = 'status_inconsistent';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::UNKNOWN_REFERENCE,
            self::AMOUNT_MISMATCH,
            self::CURRENCY_MISMATCH,
            self::CARD_NOT_PAYABLE,
            self::CONFLICTING_TRANSACTION,
            self::PROVIDER_NOT_FOUND,
            self::INVALID_STATUS,
            self::STATUS_INCONSISTENT,
        ];
    }
}
