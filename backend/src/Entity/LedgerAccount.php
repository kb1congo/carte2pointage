<?php

namespace App\Entity;

use App\Repository\LedgerAccountRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Compte du grand livre : plateforme (encaissement, frais, décaissement)
 * ou compte propre à une carte (épargne, solde crédit).
 */
#[ORM\Entity(repositoryClass: LedgerAccountRepository::class)]
#[ORM\Table(name: 'ledger_accounts')]
#[ORM\UniqueConstraint(name: 'uniq_ledger_accounts_code', columns: ['code'])]
class LedgerAccount
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $code;

    #[ORM\Column(length: 200)]
    private string $label;

    #[ORM\Column(length: 20)]
    private string $type;

    #[ORM\Column(length: 10)]
    private string $currency;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Card $card = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $code,
        string $label,
        string $type,
        string $currency,
        ?Card $card = null,
    ) {
        if ('' === $code || mb_strlen($code) > 100) {
            throw new \InvalidArgumentException('Code de compte invalide.');
        }

        $this->code = $code;
        $this->label = $label;
        $this->type = $type;
        $this->currency = $currency;
        $this->card = $card;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getCard(): ?Card
    {
        return $this->card;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
