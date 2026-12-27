<?php

declare(strict_types=1);

namespace App\Domain\Card;

final readonly class InstallmentSnapshot
{
    public function __construct(
        public int $position,
        public int $amountDue,
        public int $amountPaid = 0,
    ) {
        if ($position <= 0) {
            throw new InvalidCardRuleException('La position d’une échéance doit être strictement positive.');
        }

        if ($amountDue <= 0) {
            throw new InvalidCardRuleException('Le montant dû d’une échéance doit être strictement positif.');
        }

        if ($amountPaid < 0 || $amountPaid > $amountDue) {
            throw new InvalidCardRuleException('Le montant payé d’une échéance doit être compris entre 0 et le montant dû.');
        }
    }

    public function remaining(): int
    {
        return $this->amountDue - $this->amountPaid;
    }

    public function isPaid(): bool
    {
        return $this->amountPaid === $this->amountDue;
    }
}
