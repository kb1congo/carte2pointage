<?php

namespace App\Entity;

use App\Repository\LedgerEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Écriture du grand livre : immuable en base (trigger PostgreSQL),
 * répartie en lignes équilibrées portées par un transaction_ref.
 * Une correction se fait par écriture inverse tracée.
 */
#[ORM\Entity(repositoryClass: LedgerEntryRepository::class)]
#[ORM\Table(name: 'ledger_entries')]
#[ORM\UniqueConstraint(name: 'uniq_ledger_entries_source_key', columns: ['source_type', 'source_id', 'entry_key'])]
#[ORM\Index(name: 'idx_ledger_entries_account', columns: ['account_id'])]
#[ORM\Index(name: 'idx_ledger_entries_transaction', columns: ['transaction_ref'])]
class LedgerEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 36)]
    private string $transactionRef;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private LedgerAccount $account;

    #[ORM\Column(length: 10)]
    private string $direction;

    #[ORM\Column(type: Types::BIGINT)]
    private int $amount;

    #[ORM\Column(length: 10)]
    private string $currency;

    #[ORM\Column(length: 50)]
    private string $sourceType;

    #[ORM\Column(length: 50)]
    private string $sourceId;

    #[ORM\Column(length: 50)]
    private string $entryKey;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $transactionRef,
        LedgerAccount $account,
        string $direction,
        int $amount,
        string $currency,
        string $sourceType,
        string $sourceId,
        string $entryKey,
        ?string $description,
        \DateTimeImmutable $occurredAt,
    ) {
        if (36 !== mb_strlen($transactionRef)) {
            throw new \InvalidArgumentException('La référence de transaction comptable doit être un UUID.');
        }
        if (!in_array($direction, ['debit', 'credit'], true)) {
            throw new \InvalidArgumentException(sprintf('Sens d’écriture invalide : %s.', $direction));
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant d’une écriture doit être strictement positif.');
        }

        $this->transactionRef = $transactionRef;
        $this->account = $account;
        $this->direction = $direction;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->sourceType = $sourceType;
        $this->sourceId = $sourceId;
        $this->entryKey = $entryKey;
        $this->description = $description;
        $this->occurredAt = $occurredAt;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTransactionRef(): string
    {
        return $this->transactionRef;
    }

    public function getAccount(): LedgerAccount
    {
        return $this->account;
    }

    public function getDirection(): string
    {
        return $this->direction;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getSourceType(): string
    {
        return $this->sourceType;
    }

    public function getSourceId(): string
    {
        return $this->sourceId;
    }

    public function getEntryKey(): string
    {
        return $this->entryKey;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
