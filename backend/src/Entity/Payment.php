<?php

namespace App\Entity;

use App\Domain\Payment\PaymentStatus;
use App\Repository\PaymentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Paiement suivi par la plateforme, lié 1:1 à une intention.
 * Seul un statut "confirmed" implique des écritures au grand livre.
 */
#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\Table(name: 'payments')]
#[ORM\UniqueConstraint(name: 'uniq_payments_intent', columns: ['payment_intent_id'])]
#[ORM\UniqueConstraint(name: 'uniq_payments_provider_transaction', columns: ['provider_transaction_id'])]
#[ORM\Index(name: 'idx_payments_card', columns: ['card_id'])]
#[ORM\Index(name: 'idx_payments_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private PaymentIntent $paymentIntent;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Card $card;

    #[ORM\Column(length: 20)]
    private string $provider;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $providerTransactionId = null;

    #[ORM\Column(type: Types::BIGINT)]
    private int $amount;

    #[ORM\Column(length: 10)]
    private string $currency;

    #[ORM\Column(length: 20)]
    private string $status = PaymentStatus::PENDING;

    #[ORM\Column(type: Types::BIGINT, options: ['default' => 0])]
    private int $creditAmount = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $confirmedAt = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $providerPayload = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /**
     * @var Collection<int, PaymentAllocation>
     */
    #[ORM\OneToMany(mappedBy: 'payment', targetEntity: PaymentAllocation::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $allocations;

    public function __construct(
        PaymentIntent $paymentIntent,
        User $user,
        Card $card,
        string $provider,
        int $amount,
        string $currency,
    ) {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant du paiement doit être strictement positif.');
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->paymentIntent = $paymentIntent;
        $this->user = $user;
        $this->card = $card;
        $this->provider = $provider;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->allocations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPaymentIntent(): PaymentIntent
    {
        return $this->paymentIntent;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCard(): Card
    {
        return $this->card;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getProviderTransactionId(): ?string
    {
        return $this->providerTransactionId;
    }

    public function setProviderTransactionId(?string $providerTransactionId): static
    {
        if (null !== $providerTransactionId && '' === trim($providerTransactionId)) {
            $providerTransactionId = null;
        }
        if (null !== $providerTransactionId && mb_strlen($providerTransactionId) > 100) {
            throw new \InvalidArgumentException('L’identifiant de transaction fournisseur est trop long.');
        }
        $this->providerTransactionId = $providerTransactionId;

        return $this;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        if (!in_array($status, PaymentStatus::all(), true)) {
            throw new \InvalidArgumentException(sprintf('Statut de paiement invalide : %s.', $status));
        }
        $this->status = $status;

        return $this;
    }

    public function getCreditAmount(): int
    {
        return $this->creditAmount;
    }

    public function setCreditAmount(int $creditAmount): static
    {
        if ($creditAmount < 0) {
            throw new \InvalidArgumentException('La part en solde crédit ne peut pas être négative.');
        }
        $this->creditAmount = $creditAmount;

        return $this;
    }

    public function getConfirmedAt(): ?\DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function getProviderPayload(): ?array
    {
        return $this->providerPayload;
    }

    public function setProviderPayload(?array $providerPayload): static
    {
        $this->providerPayload = $providerPayload;

        return $this;
    }

    /**
     * @return Collection<int, PaymentAllocation>
     */
    public function getAllocations(): Collection
    {
        return $this->allocations;
    }

    public function addAllocation(PaymentAllocation $allocation): static
    {
        if (!$this->allocations->contains($allocation)) {
            $this->allocations->add($allocation);
            $allocation->setPayment($this);
        }

        return $this;
    }

    public function getAllocatedAmount(): int
    {
        $total = 0;
        foreach ($this->allocations as $allocation) {
            $total += $allocation->getAmount();
        }

        return $total;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Marque le paiement confirmé (transition unique pending → confirmed).
     */
    public function markConfirmed(
        ?string $providerTransactionId,
        int $creditAmount,
        array $providerPayload,
        ?\DateTimeImmutable $at = null,
    ): static {
        if (PaymentStatus::CONFIRMED === $this->status) {
            throw new \InvalidArgumentException('Ce paiement est déjà confirmé.');
        }
        if (PaymentStatus::PENDING !== $this->status) {
            throw new \InvalidArgumentException(sprintf(
                'Transition de confirmation impossible depuis le statut %s.',
                $this->status,
            ));
        }

        $this->status = PaymentStatus::CONFIRMED;
        $this->providerTransactionId = $providerTransactionId;
        $this->creditAmount = $creditAmount;
        $this->providerPayload = $providerPayload;
        $this->confirmedAt = $at ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this;
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
