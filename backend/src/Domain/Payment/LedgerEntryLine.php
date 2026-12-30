<?php

declare(strict_types=1);

namespace App\Domain\Payment;

final readonly class LedgerEntryLine
{
    public const DEBIT = 'debit';
    public const CREDIT = 'credit';

    public function __construct(
        public string $accountCode,
        public string $direction,
        public int $amount,
        public string $entryKey,
    ) {
        if (!in_array($direction, [self::DEBIT, self::CREDIT], true)) {
            throw new \InvalidArgumentException(sprintf('Sens d’écriture invalide : %s.', $direction));
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant d’une écriture doit être strictement positif.');
        }
        if ('' === $entryKey) {
            throw new \InvalidArgumentException('La clé d’écriture est obligatoire.');
        }
    }
}
