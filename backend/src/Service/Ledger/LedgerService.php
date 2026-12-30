<?php

declare(strict_types=1);

namespace App\Service\Ledger;

use App\Domain\Payment\LedgerAccountCode;
use App\Domain\Payment\LedgerPosting;
use App\Entity\Card;
use App\Entity\LedgerAccount;
use App\Entity\LedgerEntry;
use App\Entity\Payment;
use App\Repository\CardRepository;
use App\Repository\LedgerAccountRepository;
use App\Repository\LedgerEntryRepository;
use App\Repository\PaymentRepository;
use App\Service\Payment\PaymentReferenceGenerator;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Grand livre en partie double : écritures équilibrées et immuables,
 * soldes dérivés des écritures (ARCHITECTURE §6).
 */
final class LedgerService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LedgerAccountRepository $accounts,
        private readonly LedgerEntryRepository $entries,
        private readonly CardRepository $cards,
        private readonly PaymentRepository $payments,
        private readonly PaymentReferenceGenerator $references,
    ) {
    }

    /**
     * Écrit les lignes équilibrées d'un paiement confirmé.
     * Doit être appelé dans la transaction de confirmation (même verrou carte).
     */
    public function recordConfirmedPayment(
        Payment $payment,
        int $allocatedAmount,
        int $creditAmount,
        \DateTimeImmutable $occurredAt,
    ): void {
        $cardId = (int) $payment->getCard()->getId();
        $posting = LedgerPosting::forConfirmedPayment($cardId, $payment->getAmount(), $allocatedAmount, $creditAmount);
        $transactionRef = $this->references->uuid4();
        $sourceId = (string) $payment->getId();

        foreach ($posting->lines as $line) {
            $account = $this->ensureAccount($line->accountCode, $payment);
            $this->entityManager->persist(new LedgerEntry(
                transactionRef: $transactionRef,
                account: $account,
                direction: $line->direction,
                amount: $line->amount,
                currency: $payment->getCurrency(),
                sourceType: 'payment',
                sourceId: $sourceId,
                entryKey: $line->entryKey,
                description: sprintf('Paiement confirmé #%d', $payment->getId()),
                occurredAt: $occurredAt,
            ));
        }
    }

    /**
     * @return list<string> violations détectées (vide = invariants respectés)
     */
    public function checkInvariants(): array
    {
        $violations = [];

        foreach ($this->checkBalancedTransactions() as $violation) {
            $violations[] = $violation;
        }
        foreach ($this->checkCardBalances() as $violation) {
            $violations[] = $violation;
        }
        foreach ($this->checkPayments() as $violation) {
            $violations[] = $violation;
        }
        foreach ($this->checkInstallments() as $violation) {
            $violations[] = $violation;
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function checkBalancedTransactions(): array
    {
        $violations = [];
        $totals = [];
        foreach ($this->entries->totalsByTransaction() as $row) {
            $ref = $row['transaction_ref'];
            $totals[$ref] ??= ['debit' => 0, 'credit' => 0];
            $totals[$ref][$row['direction']] = (int) $row['total'];
        }

        foreach ($totals as $ref => $sides) {
            if ($sides['debit'] !== $sides['credit']) {
                $violations[] = sprintf(
                    'Transaction %s non équilibrée : débits %d ≠ crédits %d.',
                    $ref,
                    $sides['debit'],
                    $sides['credit'],
                );
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function checkCardBalances(): array
    {
        $violations = [];

        $paidByCard = [];
        foreach ($this->entityManager->createQuery(
            'SELECT c.id AS cardId, SUM(i.amountPaid) AS total
             FROM App\Entity\Installment i
             JOIN i.card c
             GROUP BY c.id',
        )->getArrayResult() as $row) {
            $paidByCard[(int) $row['cardId']] = (int) $row['total'];
        }

        foreach ($this->cards->findAll() as $card) {
            $cardId = (int) $card->getId();
            $savings = $this->balanceOf(LedgerAccountCode::cardSavings($cardId));
            $credit = $this->balanceOf(LedgerAccountCode::cardCredit($cardId));
            $paid = $paidByCard[$cardId] ?? 0;

            if ($savings !== $paid) {
                $violations[] = sprintf(
                    'Carte %d : épargne au grand livre %d ≠ somme des échéances payées %d.',
                    $cardId,
                    $savings,
                    $paid,
                );
            }
            if ($credit !== $card->getCreditBalance()) {
                $violations[] = sprintf(
                    'Carte %d : solde crédit au grand livre %d ≠ credit_balance %d.',
                    $cardId,
                    $credit,
                    $card->getCreditBalance(),
                );
            }

            // Invariant D-038 : credit + somme(amount_paid) = credit initial (0 en phase 3)
            // + somme des paiements confirmés de la carte.
            $confirmed = $this->sumConfirmedPaymentsForCard($cardId);
            if ($credit + $paid !== $confirmed) {
                $violations[] = sprintf(
                    'Carte %d : crédit %d + payé %d ≠ paiements confirmés %d.',
                    $cardId,
                    $credit,
                    $paid,
                    $confirmed,
                );
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function checkPayments(): array
    {
        $violations = [];

        $rows = $this->entityManager->createQuery(
            'SELECT p.id AS id, p.amount AS amount, p.creditAmount AS credit, p.status AS status
             FROM App\Entity\Payment p',
        )->getArrayResult();

        foreach ($rows as $row) {
            $paymentId = (int) $row['id'];
            $allocated = $this->sumAllocations($paymentId);
            $credit = (int) $row['credit'];

            if ('confirmed' === $row['status']) {
                if ($allocated + $credit !== (int) $row['amount']) {
                    $violations[] = sprintf(
                        'Paiement %d : imputé %d + crédit %d ≠ montant %d.',
                        $paymentId,
                        $allocated,
                        $credit,
                        (int) $row['amount'],
                    );
                }
                if ($allocated <= 0) {
                    $violations[] = sprintf('Paiement %d confirmé sans imputation.', $paymentId);
                }
                continue;
            }

            // Non confirmé : aucune écriture ni crédit ne doit exister.
            if ($allocated > 0 || $credit > 0) {
                $violations[] = sprintf('Paiement %d non confirmé mais crédité.', $paymentId);
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function checkInstallments(): array
    {
        $violations = [];

        $rows = $this->entityManager->createQuery(
            'SELECT i.id AS id, i.amountDue AS due, i.amountPaid AS paid, i.status AS status
             FROM App\Entity\Installment i',
        )->getArrayResult();

        foreach ($rows as $row) {
            $due = (int) $row['due'];
            $paid = (int) $row['paid'];
            if ($paid < 0 || $paid > $due) {
                $violations[] = sprintf('Échéance %d : payé %d hors bornes [0, %d].', (int) $row['id'], $paid, $due);
            }
            $expected = $paid <= 0 ? 'pending' : ($paid >= $due ? 'paid' : 'partial');
            if ($expected !== $row['status']) {
                $violations[] = sprintf('Échéance %d : statut %s incohérent (attendu %s).', (int) $row['id'], $row['status'], $expected);
            }
        }

        return $violations;
    }

    private function balanceOf(string $code): int
    {
        $account = $this->accounts->findOneByCode($code);
        if (null === $account) {
            return 0;
        }

        return $this->entries->netBalance((int) $account->getId());
    }

    private function sumAllocations(int $paymentId): int
    {
        return (int) $this->entityManager->createQuery(
            'SELECT COALESCE(SUM(a.amount), 0) FROM App\Entity\PaymentAllocation a WHERE a.payment = :id',
        )->setParameter('id', $paymentId)
            ->getSingleScalarResult();
    }

    private function sumConfirmedPaymentsForCard(int $cardId): int
    {
        return (int) $this->entityManager->createQuery(
            'SELECT COALESCE(SUM(p.amount), 0) FROM App\Entity\Payment p
             WHERE p.card = :cardId AND p.status = :status',
        )->setParameter('cardId', $cardId)
            ->setParameter('status', \App\Domain\Payment\PaymentStatus::CONFIRMED)
            ->getSingleScalarResult();
    }

    private function ensureAccount(string $code, Payment $payment): LedgerAccount
    {
        $existing = $this->accounts->findOneByCode($code);
        if (null !== $existing) {
            return $existing;
        }

        $cardId = LedgerAccountCode::cardIdFromAccountCode($code);
        [$label, $type] = match (true) {
            LedgerAccountCode::MTN_COLLECTIONS === $code => ['Encaissement MTN', 'asset'],
            null !== $cardId && str_ends_with($code, ':savings') => [sprintf('Épargne carte #%d', $cardId), 'liability'],
            null !== $cardId => [sprintf('Solde crédit carte #%d', $cardId), 'liability'],
            default => throw new \LogicException(sprintf('Compte de grand livre inconnu : %s.', $code)),
        };

        // Insertion insensible à la concurrence : deux paiements simultanés
        // peuvent créer le même compte, l'unicité du code fait foi.
        $this->entityManager->getConnection()->executeStatement(
            'INSERT INTO ledger_accounts (code, label, type, currency, card_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?)
             ON CONFLICT (code) DO NOTHING',
            [
                $code,
                $label,
                $type,
                $payment->getCurrency(),
                $cardId,
                (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
            ],
        );

        $account = $this->accounts->findOneByCode($code);
        if (null === $account) {
            throw new \LogicException(sprintf('Impossible de créer le compte %s.', $code));
        }

        return $account;
    }
}
