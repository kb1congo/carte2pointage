<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Card\CardStatus;
use App\Domain\Card\InstallmentSnapshot;

/**
 * Règles pures de demande de paiement (D-038) : montant strictement
 * positif, carte ouverte non complète, minimum = reste dû de l'échéance
 * impayée la plus ancienne.
 */
final class PaymentRules
{
    private function __construct()
    {
    }

    public static function requirePositiveAmount(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidPaymentRuleException(
                'Le montant du paiement doit être un entier strictement positif.',
            );
        }
    }

    public static function requirePayableCardStatus(string $cardStatus): void
    {
        if (!in_array($cardStatus, CardStatus::openIncompleteStatuses(), true)) {
            throw new InvalidPaymentRuleException(
                'Cette carte n’accepte plus de paiement.',
                ['card_status' => $cardStatus],
            );
        }
    }

    /**
     * @param list<InstallmentSnapshot> $installments
     */
    public static function minimumPaymentAmount(array $installments): int
    {
        $snapshots = $installments;
        usort($snapshots, static fn (InstallmentSnapshot $a, InstallmentSnapshot $b): int => $a->position <=> $b->position);

        if ([] === $snapshots) {
            throw new InvalidPaymentRuleException('Aucune échéance à imputer.');
        }

        foreach ($snapshots as $snapshot) {
            if (!$snapshot->isPaid()) {
                return $snapshot->remaining();
            }
        }

        throw new InvalidPaymentRuleException('Toutes les échéances sont déjà soldées.');
    }
}
