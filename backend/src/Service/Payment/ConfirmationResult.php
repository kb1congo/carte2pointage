<?php

declare(strict_types=1);

namespace App\Service\Payment;

use App\Entity\Payment;

/**
 * Issue d'une tentative de confirmation : le webhook et la réconciliation
 * partagent ce résultat (D-038).
 */
final readonly class ConfirmationResult
{
    public const CONFIRMED = 'confirmed';
    public const ALREADY_CONFIRMED = 'already_confirmed';
    public const PENDING = 'pending';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';
    public const ANOMALY = 'anomaly';
    public const IGNORED = 'ignored';

    private function __construct(
        public string $outcome,
        public ?Payment $payment,
        public ?string $anomalyReason = null,
        public int $allocatedAmount = 0,
        public int $creditAmount = 0,
    ) {
    }

    public static function confirmed(Payment $payment, int $allocatedAmount, int $creditAmount): self
    {
        return new self(self::CONFIRMED, $payment, null, $allocatedAmount, $creditAmount);
    }

    public static function alreadyConfirmed(Payment $payment): self
    {
        return new self(self::ALREADY_CONFIRMED, $payment);
    }

    public static function pending(Payment $payment): self
    {
        return new self(self::PENDING, $payment);
    }

    public static function failed(Payment $payment): self
    {
        return new self(self::FAILED, $payment);
    }

    public static function expired(Payment $payment): self
    {
        return new self(self::EXPIRED, $payment);
    }

    public static function anomaly(string $reason, ?Payment $payment): self
    {
        return new self(self::ANOMALY, $payment, $reason);
    }

    public static function ignored(Payment $payment): self
    {
        return new self(self::IGNORED, $payment);
    }
}
