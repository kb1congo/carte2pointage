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
        public ?string $reasonCode = null,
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
        [$reason, $reasonCode] = self::parseReason($rawPayload['reason'] ?? null);

        return new self(
            referenceId: $referenceId,
            status: ProviderStatus::fromProviderStatus($rawStatus),
            providerStatus: $rawStatus,
            financialTransactionId: null === $txnId || '' === $txnId ? null : (string) $txnId,
            amount: self::parseAmount($rawPayload['amount'] ?? null),
            currency: isset($rawPayload['currency']) ? strtoupper((string) $rawPayload['currency']) : null,
            externalId: isset($rawPayload['externalId']) ? (string) $rawPayload['externalId'] : null,
            reason: $reason,
            rawPayload: $rawPayload,
            reasonCode: $reasonCode,
        );
    }

    /**
     * Raison lisible d'un échec : la doc MTN renvoie `reason` sous forme
     * d'objet `{code, message}` (schéma ErrorReason) ; le code officiel est
     * conservé à part pour l'audit et le diagnostic.
     */
    public function failureReason(string $fallback): string
    {
        if (null !== $this->reasonCode && null !== $this->reason && '' !== $this->reason) {
            return $this->reasonCode.': '.$this->reason;
        }
        if (null !== $this->reasonCode) {
            return $this->reasonCode;
        }
        if (null !== $this->reason && '' !== $this->reason) {
            return $this->reason;
        }

        return $fallback;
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
     * Conversion d'un montant fourni sans jamais stocker de flottant :
     * "1000", "1000.00", 1000 et 1000.0 → 1000 ; tout autre format
     * (décimal réel, négatif) → null (incohérence, sans crédit).
     */
    private static function parseAmount(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            // Exemple MTN "amount":100 décodé en float : admis seulement
            // si la valeur est strictement entière et tenable en int.
            if (is_finite($value) && floor($value) === $value
                && $value <= (float) PHP_INT_MAX && $value >= (float) PHP_INT_MIN
            ) {
                return (int) $value;
            }

            return null;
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

    /**
     * `reason` officiel : objet ErrorReason {code, message}, parfois chaîne.
     *
     * @return array{0: ?string, 1: ?string} [message, code]
     */
    private static function parseReason(mixed $value): array
    {
        if (is_array($value)) {
            $code = isset($value['code']) && is_scalar($value['code']) ? trim((string) $value['code']) : null;
            $message = isset($value['message']) && is_scalar($value['message']) ? trim((string) $value['message']) : null;

            return [
                null !== $message && '' !== $message ? $message : null,
                null !== $code && '' !== $code ? $code : null,
            ];
        }

        if (is_scalar($value)) {
            $message = trim((string) $value);

            return ['' !== $message ? $message : null, null];
        }

        return [null, null];
    }
}
