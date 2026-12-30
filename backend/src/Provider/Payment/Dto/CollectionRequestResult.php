<?php

declare(strict_types=1);

namespace App\Provider\Payment\Dto;

/**
 * Résultat technique de la demande de paiement.
 * accepted = la demande a été acceptée par le fournisseur, PAS que le
 * client a payé : le crédit reste soumis à une confirmation.
 */
final readonly class CollectionRequestResult
{
    /**
     * @param array<string, mixed> $rawPayload
     */
    private function __construct(
        public bool $accepted,
        public array $rawPayload,
        public ?string $error,
    ) {
    }

    public static function accepted(array $rawPayload): self
    {
        return new self(true, $rawPayload, null);
    }

    public static function rejected(array $rawPayload, string $error): self
    {
        return new self(false, $rawPayload, $error);
    }
}
