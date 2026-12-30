<?php

namespace App\Entity;

use App\Domain\Payment\PaymentIntentStatus;
use App\Repository\PaymentIntentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Demande de paiement initiée par le client (option A MTN).
 * La référence externe est envoyée à MTN comme X-Reference-Id.
 */
#[ORM\Entity(repositoryClass: PaymentIntentRepository::class)]
#[ORM\Table(name: 'payment_intents')]
#[ORM\UniqueConstraint(name: 'uniq_payment_intents_external_reference', columns: ['external_reference'])]
#[ORM\UniqueConstraint(name: 'uniq_payment_intents_user_idempotency', columns: ['user_id', 'idempotency_key'])]
#[ORM\Index(name: 'idx_payment_intents_card', columns: ['card_id'])]
#[ORM\Index(name: 'idx_payment_intents_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class PaymentIntent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Card $card;

    #[ORM\Column(length: 20)]
    private string $provider;

    #[ORM\Column(length: 64)]
    private string $externalReference;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $idempotencyKey = null;

    #[ORM\Column(type: Types::BIGINT)]
    private int $amount;

    #[ORM\Column(length: 10)]
    private string $currency;

    #[ORM\Column(length: 20)]
    private string $status = PaymentIntentStatus::PENDING;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        User $user,
        Card $card,
        string $provider,
        string $externalReference,
        int $amount,
        string $currency,
        ?string $idempotencyKey = null,
        ?\DateTimeImmutable $expiresAt = null,
    ) {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant de l’intention doit être strictement positif.');
        }
        if ('' === $externalReference) {
            throw new \InvalidArgumentException('La référence externe est obligatoire.');
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->user = $user;
        $this->card = $card;
        $this->provider = $provider;
        $this->externalReference = $externalReference;
        $this->idempotencyKey = $idempotencyKey;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->expiresAt = $expiresAt;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getExternalReference(): string
    {
        return $this->externalReference;
    }

    public function getIdempotencyKey(): ?string
    {
        return $this->idempotencyKey;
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
        if (!in_array($status, PaymentIntentStatus::all(), true)) {
            throw new \InvalidArgumentException(sprintf('Statut d’intention invalide : %s.', $status));
        }
        $this->status = $status;

        return $this;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }

    public function isExpired(?\DateTimeImmutable $now = null): bool
    {
        if (null === $this->expiresAt) {
            return false;
        }
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this->expiresAt <= $now;
    }

    public function getSubmittedAt(): ?\DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function markSubmitted(?\DateTimeImmutable $at = null): static
    {
        $this->submittedAt = $at ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->status = PaymentIntentStatus::SUBMITTED;

        return $this;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function close(string $status, ?string $lastError = null, ?\DateTimeImmutable $at = null): static
    {
        if (!in_array($status, [PaymentIntentStatus::CONFIRMED, PaymentIntentStatus::FAILED, PaymentIntentStatus::EXPIRED], true)) {
            throw new \InvalidArgumentException(sprintf('Statut de clôture d’intention invalide : %s.', $status));
        }
        $this->status = $status;
        $this->closedAt = $at ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if (null !== $lastError) {
            $this->lastError = mb_substr($lastError, 0, 2000);
        }

        return $this;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function setLastError(?string $lastError): static
    {
        $this->lastError = null === $lastError ? null : mb_substr($lastError, 0, 2000);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
