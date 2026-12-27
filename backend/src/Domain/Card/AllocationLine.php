<?php

declare(strict_types=1);

namespace App\Domain\Card;

final readonly class AllocationLine
{
    public function __construct(
        public int $position,
        public int $amountDue,
        public int $previousPaidAmount,
        public int $allocatedAmount,
        public int $newPaidAmount,
        public string $newStatus,
    ) {
    }
}
