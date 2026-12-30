<?php

namespace App\Entity;

use App\Domain\Payment\PaymentAnomalyReason;
use App\Repository\PaymentAnomalyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Confirmation mise en quarantaine sans crédit automatique (D-038).
 * L'administrateur la traite en phase 6 (remboursement ou décision tracée).
 */
#[ORM\Entity(repositoryClass: PaymentAnomalyRepository::class)]
#[ORM\Table(name: 'payment_anomalies')]
#[ORM\Index(name: 'idx_payment_anomalies_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class PaymentAnomaly
{
    public const STATUS_OPEN = 'open';
    public const STATUS_RESOLVED = 'resolved';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private string $provider;

    #[ORM\Column(length: 50)]
    private string $reasonCode;

    #[ORM\Column(type: Types::JSON)]
    private array $details;

    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private ?int $amount = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $currency = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $externalReference = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $providerTransactionId = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?PaymentIntent $paymentIntent = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Payment $payment = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Card $card = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?WebhookEvent $webhookEvent = null;

    #[ORM\Column(length: 20)]
    private string $status = self::STATUS_OPEN;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $resolutionNote = null;

    public function __construct(
        string $provider,
        string $reasonCode,
        array $details = [],
        ?int $amount = null,
        ?string $currency = null,
        ?string $externalReference = null,
        ?string $providerTransactionId = null,
        ?PaymentIntent $paymentIntent = null,
        ?Payment $payment = null,
        ?Card $card = null,
        ?WebhookEvent $webhookEvent = null,
    ) {
        if ('' === $reasonCode) {
            throw new \InvalidArgumentException('Le motif d’anomalie est obligatoire.');
        }

        $this->provider = $provider;
        $this->reasonCode = $reasonCode;
        $this->details = $details;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->externalReference = $externalReference;
        $this->providerTransactionId = $providerTransactionId;
        $this->paymentIntent = $paymentIntent;
        $this->payment = $payment;
        $this->card = $card;
        $this->webhookEvent = $webhookEvent;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getReasonCode(): string
    {
        return $this->reasonCode;
    }

    public function getDetails(): array
    {
        return $this->details;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function getExternalReference(): ?string
    {
        return $this->externalReference;
    }

    public function getProviderTransactionId(): ?string
    {
        return $this->providerTransactionId;
    }

    public function getPaymentIntent(): ?PaymentIntent
    {
        return $this->paymentIntent;
    }

    public function getPayment(): ?Payment
    {
        return $this->payment;
    }

    public function getCard(): ?Card
    {
        return $this->card;
    }

    public function getWebhookEvent(): ?WebhookEvent
    {
        return $this->webhookEvent;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getResolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    public function getResolutionNote(): ?string
    {
        return $this->resolutionNote;
    }

    public static function reasonLabels(): array
    {
        return [
            PaymentAnomalyReason::UNKNOWN_REFERENCE => 'Référence inconnue',
            PaymentAnomalyReason::AMOUNT_MISMATCH => 'Montant incohérent',
            PaymentAnomalyReason::CURRENCY_MISMATCH => 'Devise incohérente',
            PaymentAnomalyReason::CARD_NOT_PAYABLE => 'Carte non payable',
            PaymentAnomalyReason::CONFLICTING_TRANSACTION => 'Transaction en conflit',
            PaymentAnomalyReason::PROVIDER_NOT_FOUND => 'Référence absente chez le fournisseur',
            PaymentAnomalyReason::INVALID_STATUS => 'Statut fournisseur invalide',
            PaymentAnomalyReason::STATUS_INCONSISTENT => 'Statut incohérent',
        ];
    }
}
