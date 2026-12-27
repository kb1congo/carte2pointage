<?php

declare(strict_types=1);

namespace App\Domain\Card;

/**
 * Calcul pur de l'objectif à échéances fixes (D-037).
 */
final class CardQuoteCalculator
{
    public function calculate(int $requestedTargetAmount, int $installmentCount, int $carriedAmount = 0): QuoteCalculation
    {
        if ($requestedTargetAmount <= 0) {
            throw new InvalidCardRuleException('L’objectif demandé doit être un entier strictement positif.');
        }

        if ($installmentCount <= 0) {
            throw new InvalidCardRuleException('Le nombre d’échéances doit être strictement positif.');
        }

        if ($carriedAmount < 0) {
            throw new InvalidCardRuleException('Le solde reporté ne peut pas être négatif.');
        }

        $installmentAmount = intdiv($requestedTargetAmount - 1, $installmentCount) + 1;

        if ($installmentAmount > intdiv(PHP_INT_MAX, $installmentCount)) {
            throw new InvalidCardRuleException('Le montant des échéances dépasse la capacité de calcul.');
        }

        $baseTargetAmount = $installmentAmount * $installmentCount;

        if ($baseTargetAmount > PHP_INT_MAX - $carriedAmount) {
            throw new InvalidCardRuleException('L’objectif final dépasse la capacité de calcul.');
        }

        $targetAmount = $baseTargetAmount + $carriedAmount;

        return new QuoteCalculation(
            requestedTargetAmount: $requestedTargetAmount,
            installmentCount: $installmentCount,
            installmentAmount: $installmentAmount,
            baseTargetAmount: $baseTargetAmount,
            carriedAmount: $carriedAmount,
            targetAmount: $targetAmount,
            difference: $targetAmount - $requestedTargetAmount,
        );
    }
}
