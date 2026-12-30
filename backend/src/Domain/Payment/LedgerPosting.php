<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * Écritures équilibrées du grand livre pour un événement financier donné.
 *
 * Un paiement confirmé débite le compte d'encaissement MTN et crédite
 * l'épargne de la carte (part imputée) et son solde crédit (part versée au
 * crédit). Les écritures sont immuables en base ; une correction se fait par
 * écriture inverse tracée (ARCHITECTURE §6).
 */
final readonly class LedgerPosting
{
    /**
     * @param list<LedgerEntryLine> $lines
     */
    public function __construct(
        public array $lines,
    ) {
        if ([] === $lines) {
            throw new \InvalidArgumentException('Une écriture comptable ne peut pas être vide.');
        }

        $keys = [];
        foreach ($lines as $line) {
            if (isset($keys[$line->entryKey])) {
                throw new \InvalidArgumentException(sprintf('Clé d’écriture dupliquée : %s.', $line->entryKey));
            }
            $keys[$line->entryKey] = true;
        }

        if ($this->totalDebit() !== $this->totalCredit()) {
            throw new \InvalidArgumentException('Les écritures doivent être équilibrées (débits = crédits).');
        }
    }

    public static function forConfirmedPayment(
        int $cardId,
        int $amount,
        int $allocatedAmount,
        int $creditAmount,
    ): self {
        PaymentRules::requirePositiveAmount($amount);

        if ($allocatedAmount <= 0) {
            throw new \InvalidArgumentException('La part imputée aux échéances doit être strictement positive.');
        }
        if ($creditAmount < 0) {
            throw new \InvalidArgumentException('La part versée en solde crédit ne peut pas être négative.');
        }
        if ($allocatedAmount + $creditAmount !== $amount) {
            throw new \InvalidArgumentException(
                'Le montant confirmé doit être égal à la somme imputée et à la part en solde crédit.',
            );
        }

        $lines = [
            new LedgerEntryLine(
                LedgerAccountCode::MTN_COLLECTIONS,
                LedgerEntryLine::DEBIT,
                $amount,
                'encaissement',
            ),
            new LedgerEntryLine(
                LedgerAccountCode::cardSavings($cardId),
                LedgerEntryLine::CREDIT,
                $allocatedAmount,
                'epargne',
            ),
        ];

        if ($creditAmount > 0) {
            $lines[] = new LedgerEntryLine(
                LedgerAccountCode::cardCredit($cardId),
                LedgerEntryLine::CREDIT,
                $creditAmount,
                'solde_credit',
            );
        }

        return new self($lines);
    }

    public function totalDebit(): int
    {
        $total = 0;
        foreach ($this->lines as $line) {
            if (LedgerEntryLine::DEBIT === $line->direction) {
                $total += $line->amount;
            }
        }

        return $total;
    }

    public function totalCredit(): int
    {
        $total = 0;
        foreach ($this->lines as $line) {
            if (LedgerEntryLine::CREDIT === $line->direction) {
                $total += $line->amount;
            }
        }

        return $total;
    }
}
