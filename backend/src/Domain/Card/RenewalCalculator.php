<?php

declare(strict_types=1);

namespace App\Domain\Card;

/**
 * Calcul pur du renouvellement (D-040). L'exécution financière relève de la
 * phase 5 ; ce calculateur produit le devis et les valeurs de la nouvelle carte.
 */
final class RenewalCalculator
{
    public function __construct(
        private readonly FeeCalculator $feeCalculator = new FeeCalculator(),
    ) {
    }

    public function eligibility(
        string $status,
        \DateTimeImmutable $endDate,
        \DateTimeImmutable $referenceDate,
    ): RenewalEligibility {
        $reasons = [];

        if (CardStatus::COMPLETE !== $status) {
            if (CardStatus::CLOSED === $status || CardStatus::RENEWED === $status) {
                $reasons[] = 'La carte est clôturée ou déjà renouvelée.';
            } else {
                $reasons[] = 'La carte doit être complète (toutes les échéances soldées).';
            }
        }

        if (CardDate::normalize($referenceDate) < CardDate::normalize($endDate)) {
            $reasons[] = 'La date de fin de la carte n’est pas atteinte.';
        }

        return new RenewalEligibility([] === $reasons, $reasons);
    }

    /**
     * @param list<InstallmentSnapshot> $installments
     */
    public function calculate(
        string $oldOrigin,
        string $oldStatus,
        \DateTimeImmutable $oldEndDate,
        array $installments,
        int $carriedOldAmount,
        int $creditOldAmount,
        \DateTimeImmutable $effectiveDate,
    ): RenewalQuote {
        if ($carriedOldAmount < 0 || $creditOldAmount < 0) {
            throw new InvalidCardRuleException('Les soldes ne peuvent pas être négatifs.');
        }

        $eligibility = $this->eligibility($oldStatus, $oldEndDate, $effectiveDate);
        if (!$eligibility->eligible) {
            throw new InvalidCardRuleException(implode(' ', $eligibility->reasons), ['reasons' => $eligibility->reasons]);
        }

        if ([] === $installments) {
            throw new InvalidCardRuleException('Aucune échéance sur la carte à renouveler.');
        }

        $paidOld = 0;
        $baseOld = 0;
        foreach ($installments as $installment) {
            if (!$installment->isPaid()) {
                throw new InvalidCardRuleException('Toutes les échéances doivent être intégralement soldées.');
            }
            $paidOld += $installment->amountPaid;
            $baseOld += $installment->amountDue;
        }

        if ($paidOld > PHP_INT_MAX - $carriedOldAmount) {
            throw new InvalidCardRuleException('L’assiette du renouvellement dépasse la capacité de calcul.');
        }

        $basis = $paidOld + $carriedOldAmount;
        $rate = $this->feeCalculator->rateBasisPoints($oldOrigin, true, true);
        $fee = $this->feeCalculator->calculate($basis, $rate);
        $carriedNew = $fee->netAmount;
        $baseNew = $baseOld;

        if ($carriedNew > PHP_INT_MAX - $baseNew) {
            throw new InvalidCardRuleException('L’objectif de la nouvelle carte dépasse la capacité de calcul.');
        }

        $targetNew = $carriedNew + $baseNew;

        if ($targetNew > PHP_INT_MAX - $creditOldAmount) {
            throw new InvalidCardRuleException('La valeur totale de la nouvelle carte dépasse la capacité de calcul.');
        }

        return new RenewalQuote(
            paidOldAmount: $paidOld,
            carriedOldAmount: $carriedOldAmount,
            basisAmount: $basis,
            feeRateBasisPoints: $rate,
            feeAmount: $fee->feeAmount,
            carriedNewAmount: $carriedNew,
            baseNewAmount: $baseNew,
            targetNewAmount: $targetNew,
            creditTransferredAmount: $creditOldAmount,
            totalValueAtTermAmount: $targetNew + $creditOldAmount,
            effectiveDate: CardDate::normalize($effectiveDate),
        );
    }
}
