<?php

declare(strict_types=1);

namespace App\Domain\Card;

final readonly class ClosureCalculation
{
    public function __construct(
        public int $basisAmount,
        public int $rateBasisPoints,
        public int $feeAmount,
        public int $netSavingsAmount,
        public int $creditBalanceAmount,
        public int $totalRestitutedAmount,
    ) {
    }
}
