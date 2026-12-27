<?php

declare(strict_types=1);

namespace App\Domain\Card;

/**
 * Imputation d'un paiement confirmé (D-038) : échéance impayée la plus
 * ancienne d'abord, puis les suivantes ; le dépassement de la dernière
 * échéance devient un solde crédit.
 */
final class AllocationCalculator
{
    /**
     * @param list<InstallmentSnapshot> $installments
     */
    public function calculate(string $cardStatus, array $installments, int $paymentAmount): AllocationResult
    {
        if ($paymentAmount <= 0) {
            throw new InvalidCardRuleException('Le montant du paiement doit être strictement positif.');
        }

        if (in_array($cardStatus, [CardStatus::COMPLETE, CardStatus::CLOSED, CardStatus::RENEWED], true)) {
            throw new InvalidCardRuleException('Cette carte n’accepte plus de paiement.');
        }

        if (!in_array($cardStatus, CardStatus::openIncompleteStatuses(), true)) {
            throw new InvalidCardRuleException(sprintf('Statut de carte invalide : %s.', $cardStatus));
        }

        $snapshots = $installments;
        usort($snapshots, static fn (InstallmentSnapshot $a, InstallmentSnapshot $b): int => $a->position <=> $b->position);

        if ([] === $snapshots) {
            throw new InvalidCardRuleException('Aucune échéance à imputer.');
        }

        $oldestUnpaid = null;
        foreach ($snapshots as $snapshot) {
            if (!$snapshot->isPaid()) {
                $oldestUnpaid = $snapshot;
                break;
            }
        }

        if (null === $oldestUnpaid) {
            throw new InvalidCardRuleException('Toutes les échéances sont déjà soldées.');
        }

        $minimum = $oldestUnpaid->remaining();
        if ($paymentAmount < $minimum) {
            throw new InvalidCardRuleException(
                sprintf('Le montant du paiement est inférieur au minimum de %d XAF.', $minimum),
                ['minimum_payment_amount' => $minimum],
            );
        }

        $remainingPayment = $paymentAmount;
        $lines = [];
        $allocatedTotal = 0;

        foreach ($snapshots as $snapshot) {
            if (0 === $remainingPayment) {
                break;
            }

            $remainingDue = $snapshot->remaining();
            if (0 === $remainingDue) {
                continue;
            }

            $allocated = min($remainingDue, $remainingPayment);
            $newPaid = $snapshot->amountPaid + $allocated;
            $lines[] = new AllocationLine(
                position: $snapshot->position,
                amountDue: $snapshot->amountDue,
                previousPaidAmount: $snapshot->amountPaid,
                allocatedAmount: $allocated,
                newPaidAmount: $newPaid,
                newStatus: InstallmentStatus::forAmounts($snapshot->amountDue, $newPaid),
            );

            $allocatedTotal += $allocated;
            $remainingPayment -= $allocated;
        }

        $newPaidByPosition = [];
        foreach ($lines as $line) {
            $newPaidByPosition[$line->position] = $line->newPaidAmount;
        }

        $cardComplete = true;
        foreach ($snapshots as $snapshot) {
            $paid = $newPaidByPosition[$snapshot->position] ?? $snapshot->amountPaid;
            if ($paid < $snapshot->amountDue) {
                $cardComplete = false;
                break;
            }
        }

        return new AllocationResult(
            lines: $lines,
            allocatedAmount: $allocatedTotal,
            creditAddedAmount: $remainingPayment,
            minimumPaymentAmount: $minimum,
            cardComplete: $cardComplete,
        );
    }
}
