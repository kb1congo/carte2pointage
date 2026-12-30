<?php

namespace App\Entity;

use App\Repository\PaymentAllocationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Lien paiement → échéance avec le montant imputé (D-038).
 */
#[ORM\Entity(repositoryClass: PaymentAllocationRepository::class)]
#[ORM\Table(name: 'payment_allocations')]
#[ORM\UniqueConstraint(name: 'uniq_payment_allocations_payment_installment', columns: ['payment_id', 'installment_id'])]
class PaymentAllocation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'allocations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Payment $payment;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Installment $installment;

    #[ORM\Column(type: Types::BIGINT)]
    private int $amount;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Payment $payment, Installment $installment, int $amount)
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant imputé doit être strictement positif.');
        }

        $this->payment = $payment;
        $this->installment = $installment;
        $this->amount = $amount;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $payment->addAllocation($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPayment(): Payment
    {
        return $this->payment;
    }

    public function setPayment(Payment $payment): static
    {
        $this->payment = $payment;

        return $this;
    }

    public function getInstallment(): Installment
    {
        return $this->installment;
    }

    public function setInstallment(Installment $installment): static
    {
        $this->installment = $installment;

        return $this;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
