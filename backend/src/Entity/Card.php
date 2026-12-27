<?php

namespace App\Entity;

use App\Domain\Card\CardDate;
use App\Domain\Card\CardOrigin;
use App\Domain\Card\CardStatus;
use App\Repository\CardRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CardRepository::class)]
#[ORM\Table(name: 'cards')]
#[ORM\Index(name: 'idx_cards_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_cards_status', columns: ['status'])]
#[ORM\Index(name: 'idx_cards_user_status', columns: ['user_id', 'status'])]
#[ORM\HasLifecycleCallbacks]
class Card
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?self $parentCard = null;

    #[ORM\Column(length: 20)]
    private string $origin;

    #[ORM\Column(length: 20)]
    private string $durationType;

    #[ORM\Column(length: 20)]
    private string $frequency;

    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private ?int $requestedTargetAmount = null;

    #[ORM\Column]
    private int $installmentCount;

    #[ORM\Column(type: Types::BIGINT)]
    private int $installmentAmount;

    #[ORM\Column(type: Types::BIGINT)]
    private int $baseTargetAmount;

    #[ORM\Column(type: Types::BIGINT)]
    private int $carriedAmount;

    #[ORM\Column(type: Types::BIGINT)]
    private int $targetAmount;

    #[ORM\Column(type: Types::BIGINT)]
    private int $acceptedTargetAmount;

    #[ORM\Column(type: Types::BIGINT)]
    private int $creditBalance = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $startDate;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $endDate;

    #[ORM\Column(length: 20)]
    private string $status = CardStatus::ACTIVE;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private TermsVersion $termsVersion;

    #[ORM\Column]
    private \DateTimeImmutable $acceptedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastConfirmedPaymentAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dormantAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /**
     * @var Collection<int, Installment>
     */
    #[ORM\OneToMany(mappedBy: 'card', targetEntity: Installment::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $installments;

    public function __construct(
        User $user,
        TermsVersion $termsVersion,
        string $origin,
        string $durationType,
        string $frequency,
        int $installmentCount,
        int $installmentAmount,
        int $baseTargetAmount,
        int $carriedAmount,
        ?int $requestedTargetAmount,
        int $acceptedTargetAmount,
        \DateTimeImmutable $startDate,
        \DateTimeImmutable $endDate,
        \DateTimeImmutable $acceptedAt,
        ?self $parentCard = null,
    ) {
        if (!in_array($origin, CardOrigin::all(), true)) {
            throw new \InvalidArgumentException(sprintf('Origine de carte invalide : %s.', $origin));
        }
        if ($installmentCount <= 0 || $installmentAmount <= 0 || $carriedAmount < 0) {
            throw new \InvalidArgumentException('Montants ou nombre d’échéances invalides.');
        }
        if ($installmentAmount > intdiv(PHP_INT_MAX, $installmentCount)) {
            throw new \InvalidArgumentException('Montant de base dépasse la capacité de calcul.');
        }
        if ($baseTargetAmount !== $installmentAmount * $installmentCount) {
            throw new \InvalidArgumentException('baseTargetAmount doit être égal à installmentAmount × installmentCount.');
        }
        if ($baseTargetAmount > PHP_INT_MAX - $carriedAmount) {
            throw new \InvalidArgumentException('Objectif final dépasse la capacité de calcul.');
        }
        $targetAmount = $baseTargetAmount + $carriedAmount;
        if ($acceptedTargetAmount !== $targetAmount) {
            throw new \InvalidArgumentException('L’objectif accepté doit correspondre à l’objectif final.');
        }

        $this->user = $user;
        $this->termsVersion = $termsVersion;
        $this->origin = $origin;
        $this->parentCard = $parentCard;
        $this->durationType = $durationType;
        $this->frequency = $frequency;
        $this->installmentCount = $installmentCount;
        $this->installmentAmount = $installmentAmount;
        $this->baseTargetAmount = $baseTargetAmount;
        $this->carriedAmount = $carriedAmount;
        $this->requestedTargetAmount = $requestedTargetAmount;
        $this->targetAmount = $targetAmount;
        $this->acceptedTargetAmount = $acceptedTargetAmount;
        $this->startDate = CardDate::normalize($startDate);
        $this->endDate = CardDate::normalize($endDate);
        $this->acceptedAt = $acceptedAt;
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->installments = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getParentCard(): ?self
    {
        return $this->parentCard;
    }

    public function getOrigin(): string
    {
        return $this->origin;
    }

    public function isRenewedOrigin(): bool
    {
        return CardOrigin::RENEWED === $this->origin;
    }

    public function getDurationType(): string
    {
        return $this->durationType;
    }

    public function getFrequency(): string
    {
        return $this->frequency;
    }

    public function getRequestedTargetAmount(): ?int
    {
        return $this->requestedTargetAmount;
    }

    public function getInstallmentCount(): int
    {
        return $this->installmentCount;
    }

    public function getInstallmentAmount(): int
    {
        return $this->installmentAmount;
    }

    public function getBaseTargetAmount(): int
    {
        return $this->baseTargetAmount;
    }

    public function getCarriedAmount(): int
    {
        return $this->carriedAmount;
    }

    public function getTargetAmount(): int
    {
        return $this->targetAmount;
    }

    public function getAcceptedTargetAmount(): int
    {
        return $this->acceptedTargetAmount;
    }

    public function getCreditBalance(): int
    {
        return $this->creditBalance;
    }

    public function setCreditBalance(int $creditBalance): static
    {
        if ($creditBalance < 0) {
            throw new \InvalidArgumentException('Le solde crédit ne peut pas être négatif.');
        }
        $this->creditBalance = $creditBalance;

        return $this;
    }

    public function getStartDate(): \DateTimeImmutable
    {
        return $this->startDate;
    }

    public function getEndDate(): \DateTimeImmutable
    {
        return $this->endDate;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        if (!in_array($status, CardStatus::all(), true)) {
            throw new \InvalidArgumentException(sprintf('Statut de carte invalide : %s.', $status));
        }
        $this->status = $status;

        return $this;
    }

    public function getTermsVersion(): TermsVersion
    {
        return $this->termsVersion;
    }

    public function getAcceptedAt(): \DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function getLastConfirmedPaymentAt(): ?\DateTimeImmutable
    {
        return $this->lastConfirmedPaymentAt;
    }

    public function setLastConfirmedPaymentAt(?\DateTimeImmutable $lastConfirmedPaymentAt): static
    {
        $this->lastConfirmedPaymentAt = $lastConfirmedPaymentAt;

        return $this;
    }

    public function getDormantAt(): ?\DateTimeImmutable
    {
        return $this->dormantAt;
    }

    public function setDormantAt(?\DateTimeImmutable $dormantAt): static
    {
        $this->dormantAt = $dormantAt;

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

    /**
     * @return Collection<int, Installment>
     */
    public function getInstallments(): Collection
    {
        return $this->installments;
    }

    public function addInstallment(Installment $installment): static
    {
        if (!$this->installments->contains($installment)) {
            $this->installments->add($installment);
            $installment->setCard($this);
        }

        return $this;
    }

    public function getTotalPaidAmount(): int
    {
        $total = 0;
        foreach ($this->installments as $installment) {
            $total += $installment->getAmountPaid();
        }

        return $total;
    }

    public function areAllInstallmentsPaid(): bool
    {
        if ($this->installments->isEmpty()) {
            return false;
        }
        foreach ($this->installments as $installment) {
            if (!$installment->isPaid()) {
                return false;
            }
        }

        return true;
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
