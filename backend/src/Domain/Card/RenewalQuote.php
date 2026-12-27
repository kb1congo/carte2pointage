<?php

declare(strict_types=1);

namespace App\Domain\Card;

final readonly class RenewalQuote
{
    public function __construct(
        public int $paidOldAmount,
        public int $carriedOldAmount,
        public int $basisAmount,
        public int $feeRateBasisPoints,
        public int $feeAmount,
        public int $carriedNewAmount,
        public int $baseNewAmount,
        public int $targetNewAmount,
        public int $creditTransferredAmount,
        public int $totalValueAtTermAmount,
        public \DateTimeImmutable $effectiveDate,
    ) {
    }
}
