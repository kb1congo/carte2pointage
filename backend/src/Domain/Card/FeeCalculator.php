<?php

declare(strict_types=1);

namespace App\Domain\Card;

/**
 * Frais de clôture et de renouvellement (D-012, D-028, D-029, D-040).
 *
 * L'assiette est toujours `somme(amount_paid) + carried_amount` ; le solde
 * crédit en est exclu et n'est ajouté qu'au montant total restitué.
 * Les taux sont exprimés en points de base (3 % = 300, 3,5 % = 350).
 */
final class FeeCalculator
{
    public const BASIS_POINTS_DENOMINATOR = 10_000;

    public const RATE_INITIAL_ON_TIME = 300;
    public const RATE_INITIAL_EARLY = 350;
    public const RATE_RENEWED_ON_TIME = 0;
    public const RATE_RENEWED_EARLY = 350;

    public function rateBasisPoints(string $origin, bool $termReached, bool $allInstallmentsPaid): int
    {
        if (!in_array($origin, CardOrigin::all(), true)) {
            throw new InvalidCardRuleException(sprintf('Origine de carte inconnue : %s.', $origin));
        }

        if (CardOrigin::RENEWED === $origin) {
            return $termReached && $allInstallmentsPaid
                ? self::RATE_RENEWED_ON_TIME
                : self::RATE_RENEWED_EARLY;
        }

        return $termReached && $allInstallmentsPaid
            ? self::RATE_INITIAL_ON_TIME
            : self::RATE_INITIAL_EARLY;
    }

    public function calculate(int $basisAmount, int $rateBasisPoints): FeeCalculation
    {
        if ($basisAmount < 0) {
            throw new InvalidCardRuleException('L’assiette des frais ne peut pas être négative.');
        }

        if ($rateBasisPoints < 0) {
            throw new InvalidCardRuleException('Le taux de frais ne peut pas être négatif.');
        }

        if ($basisAmount > intdiv(PHP_INT_MAX, self::BASIS_POINTS_DENOMINATOR)) {
            throw new InvalidCardRuleException('L’assiette des frais dépasse la capacité de calcul.');
        }

        $numerator = $basisAmount * $rateBasisPoints;
        $feeAmount = intdiv($numerator + self::BASIS_POINTS_DENOMINATOR - 1, self::BASIS_POINTS_DENOMINATOR);

        return new FeeCalculation(
            basisAmount: $basisAmount,
            rateBasisPoints: $rateBasisPoints,
            feeAmount: $feeAmount,
            netAmount: $basisAmount - $feeAmount,
        );
    }

    public function calculateClosure(
        int $paidAmount,
        int $carriedAmount,
        int $creditBalance,
        string $origin,
        bool $termReached,
        bool $allInstallmentsPaid,
    ): ClosureCalculation {
        if ($paidAmount < 0 || $carriedAmount < 0 || $creditBalance < 0) {
            throw new InvalidCardRuleException('Les montants de clôture ne peuvent pas être négatifs.');
        }

        if ($paidAmount > PHP_INT_MAX - $carriedAmount) {
            throw new InvalidCardRuleException('L’assiette des frais dépasse la capacité de calcul.');
        }

        $basisAmount = $paidAmount + $carriedAmount;
        $rateBasisPoints = $this->rateBasisPoints($origin, $termReached, $allInstallmentsPaid);
        $fee = $this->calculate($basisAmount, $rateBasisPoints);

        if ($fee->netAmount > PHP_INT_MAX - $creditBalance) {
            throw new InvalidCardRuleException('Le montant restitué dépasse la capacité de calcul.');
        }

        return new ClosureCalculation(
            basisAmount: $basisAmount,
            rateBasisPoints: $rateBasisPoints,
            feeAmount: $fee->feeAmount,
            netSavingsAmount: $fee->netAmount,
            creditBalanceAmount: $creditBalance,
            totalRestitutedAmount: $fee->netAmount + $creditBalance,
        );
    }
}
