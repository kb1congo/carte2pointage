<?php

declare(strict_types=1);

namespace App\Provider\Payment\Dto;

/**
 * Demande de paiement (option A) à transmettre au fournisseur.
 */
final readonly class CollectionRequest
{
    public function __construct(
        public string $externalReference,
        public int $amount,
        public string $currency,
        public string $payerMsisdn,
        public string $payerMessage,
        public string $callbackUrl,
    ) {
        if ('' === $externalReference) {
            throw new \InvalidArgumentException('La référence externe est obligatoire.');
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant doit être strictement positif.');
        }
        if ('' === $payerMsisdn) {
            throw new \InvalidArgumentException('Le numéro du payeur est obligatoire.');
        }
    }
}
