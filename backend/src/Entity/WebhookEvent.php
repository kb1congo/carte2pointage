<?php

namespace App\Entity;

use App\Domain\Payment\WebhookEventStatus;
use App\Repository\WebhookEventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Journal des événements webhook reçus, avec déduplication par clé unique.
 * Le callback seul ne crédite jamais : il déclenche une revérification.
 */
#[ORM\Entity(repositoryClass: WebhookEventRepository::class)]
#[ORM\Table(name: 'webhook_events')]
#[ORM\UniqueConstraint(name: 'uniq_webhook_events_provider_dedup', columns: ['provider', 'dedup_key'])]
#[ORM\Index(name: 'idx_webhook_events_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class WebhookEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private string $provider;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $externalEventId = null;

    #[ORM\Column(length: 64)]
    private string $dedupKey;

    #[ORM\Column(type: Types::JSON)]
    private array $payload;

    #[ORM\Column(length: 20)]
    private string $status = WebhookEventStatus::RECEIVED;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?PaymentIntent $paymentIntent = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Payment $payment = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $errorMessage = null;

    #[ORM\Column]
    private \DateTimeImmutable $receivedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $provider,
        string $dedupKey,
        array $payload,
        ?string $externalEventId = null,
        ?\DateTimeImmutable $receivedAt = null,
    ) {
        if ('' === $dedupKey || mb_strlen($dedupKey) > 64) {
            throw new \InvalidArgumentException('Clé de déduplication invalide.');
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->provider = $provider;
        $this->dedupKey = $dedupKey;
        $this->payload = $payload;
        $this->externalEventId = $externalEventId;
        $this->receivedAt = $receivedAt ?? $now;
        $this->createdAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getExternalEventId(): ?string
    {
        return $this->externalEventId;
    }

    public function getDedupKey(): string
    {
        return $this->dedupKey;
    }

    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getPaymentIntent(): ?PaymentIntent
    {
        return $this->paymentIntent;
    }

    public function getPayment(): ?Payment
    {
        return $this->payment;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function getReceivedAt(): \DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function getProcessedAt(): ?\DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function markProcessed(
        string $status,
        ?PaymentIntent $paymentIntent = null,
        ?Payment $payment = null,
        ?string $errorMessage = null,
    ): static {
        if (!in_array($status, WebhookEventStatus::all(), true) || WebhookEventStatus::RECEIVED === $status) {
            throw new \InvalidArgumentException(sprintf('Statut de traitement invalide : %s.', $status));
        }

        $this->status = $status;
        $this->paymentIntent = $paymentIntent;
        $this->payment = $payment;
        $this->errorMessage = null === $errorMessage ? null : mb_substr($errorMessage, 0, 4000);
        $this->processedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this;
    }
}
