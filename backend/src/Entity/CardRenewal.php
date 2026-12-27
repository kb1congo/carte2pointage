<?php

namespace App\Entity;

use App\Domain\Card\CardDate;
use App\Repository\CardRenewalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CardRenewalRepository::class)]
#[ORM\Table(name: 'card_renewals')]
#[ORM\UniqueConstraint(name: 'uniq_card_renewals_old_card', columns: ['old_card_id'])]
#[ORM\UniqueConstraint(name: 'uniq_card_renewals_new_card', columns: ['new_card_id'])]
class CardRenewal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Card $oldCard;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Card $newCard;

    #[ORM\Column(type: Types::BIGINT)]
    private int $baseTargetAmount;

    #[ORM\Column(type: Types::BIGINT)]
    private int $carriedAmount;

    #[ORM\Column(type: Types::BIGINT)]
    private int $creditBalance;

    #[ORM\Column(type: Types::BIGINT)]
    private int $feeAmount;

    #[ORM\Column]
    private int $feeRateBasisPoints;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $effectiveDate;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Card $oldCard,
        Card $newCard,
        int $baseTargetAmount,
        int $carriedAmount,
        int $creditBalance,
        int $feeAmount,
        int $feeRateBasisPoints,
        \DateTimeImmutable $effectiveDate,
    ) {
        $this->oldCard = $oldCard;
        $this->newCard = $newCard;
        $this->baseTargetAmount = $baseTargetAmount;
        $this->carriedAmount = $carriedAmount;
        $this->creditBalance = $creditBalance;
        $this->feeAmount = $feeAmount;
        $this->feeRateBasisPoints = $feeRateBasisPoints;
        $this->effectiveDate = CardDate::normalize($effectiveDate);
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOldCard(): Card
    {
        return $this->oldCard;
    }

    public function getNewCard(): Card
    {
        return $this->newCard;
    }

    public function getBaseTargetAmount(): int
    {
        return $this->baseTargetAmount;
    }

    public function getCarriedAmount(): int
    {
        return $this->carriedAmount;
    }

    public function getCreditBalance(): int
    {
        return $this->creditBalance;
    }

    public function getFeeAmount(): int
    {
        return $this->feeAmount;
    }

    public function getFeeRateBasisPoints(): int
    {
        return $this->feeRateBasisPoints;
    }

    public function getEffectiveDate(): \DateTimeImmutable
    {
        return $this->effectiveDate;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
