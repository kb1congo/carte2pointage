<?php

declare(strict_types=1);

namespace App\Provider\Payment\Dto;

use App\Provider\Payment\ProviderStatus;

/**
 * Statut d'un paiement tel que relu auprès du fournisseur.
 * C'est cette lecture — et jamais le callback seul — qui fait foi.
 */
final readonly class CollectionStatusResult
{
    /**
     * @param array<string, mixed> $rawPayload
     */
    public function __construct(
        public string $referenceId,
        public string $status,
        public string $providerStatus,
        public ?string $financialTransactionId,
        public ?int $amount,
        public ?string $currency,
        public ?string $externalId,
        public ?string $reason,
        public array $rawPayload,
    ) {
    }

    /**
     * @param array<string, mixed> $rawPayload
     */
    public static function fromProviderPayload(array $rawPayload): self
    {
        $referenceId = (string) ($rawPayload['referenceId'] ?? $rawPayload['externalId'] ?? '');
        $rawStatus = (string) ($rawPayload['status'] ?? '');
        $txnId = $rawPayload['financialTransactionId'] ?? null;

        return new self(
            referenceId: $referenceId,
            status: ProviderStatus::fromProviderStatus($rawStatus),
            providerStatus: $rawStatus,
            financialTransactionId: null === $txnId || '' === $txnId ? null : (string) $txnId,
            amount: self::parseAmount($rawPayload['amount'] ?? null),
            currency: isset($rawPayload['currency']) ? strtoupper((string) $rawPayload['currency']) : null,
            externalId: isset($rawPayload['externalId']) ? (string) $rawPayload['externalId'] : null,
            reason: isset($rawPayload['reason']) ? (string) $rawPayload['reason'] : null,
            rawPayload: $rawPayload,
        );
    }

    public static function notFound(string $referenceId): self
    {
        return new self(
            referenceId: $referenceId,
            status: ProviderStatus::NOT_FOUND,
            providerStatus: 'NOT_FOUND',
            financialTransactionId: null,
            amount: null,
            currency: null,
            externalId: null,
            reason: 'Référence inconnue auprès du fournisseur.',
            rawPayload: [],
        );
    }

    public static function pending(string $referenceId): self
    {
        return new self(
            referenceId: $referenceId,
            status: ProviderStatus::PENDING,
            providerStatus: 'PENDING',
            financialTransactionId: null,
            amount: null,
            currency: null,
            externalId: null,
            reason: null,
            rawPayload: [],
        );
    }

    /**
     * Conversion d'un montant fourni sans jamais passer par un flottant :
     * "1000" ou "1000.00" → 1000 ; tout autre format → null (incohérence).
     */
    private static function parseAmount(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if (preg_match('/^(\d+)(\.0+)?$/', $value, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }
}
