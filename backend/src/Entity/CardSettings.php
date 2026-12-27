<?php

namespace App\Entity;

use App\Repository\CardSettingsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CardSettingsRepository::class)]
#[ORM\Table(name: 'card_settings')]
class CardSettings
{
    public const SINGLETON_ID = 1;

    public const DEFAULT_MINIMUM_WEEKLY_AMOUNT = 1000;
    public const DEFAULT_MINIMUM_LONG_AMOUNT = 5000;
    public const DEFAULT_MAX_OPEN_INCOMPLETE_CARDS = 10;

    #[ORM\Id]
    #[ORM\Column]
    private int $id = self::SINGLETON_ID;

    #[ORM\Column(type: Types::BIGINT)]
    #[Assert\Positive(message: 'Le minimum hebdomadaire doit être un entier strictement positif.')]
    private int $minimumWeeklyAmount = self::DEFAULT_MINIMUM_WEEKLY_AMOUNT;

    #[ORM\Column(type: Types::BIGINT)]
    #[Assert\Positive(message: 'Le minimum des durées supérieures à une semaine doit être un entier strictement positif.')]
    private int $minimumLongAmount = self::DEFAULT_MINIMUM_LONG_AMOUNT;

    #[ORM\Column]
    #[Assert\Positive(message: 'Le nombre maximal de cartes ouvertes doit être strictement positif.')]
    private int $maxOpenIncompleteCards = self::DEFAULT_MAX_OPEN_INCOMPLETE_CARDS;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $updatedBy = null;

    public function __construct()
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getMinimumWeeklyAmount(): int
    {
        return $this->minimumWeeklyAmount;
    }

    public function setMinimumWeeklyAmount(int $minimumWeeklyAmount): static
    {
        $this->minimumWeeklyAmount = $minimumWeeklyAmount;

        return $this;
    }

    public function getMinimumLongAmount(): int
    {
        return $this->minimumLongAmount;
    }

    public function setMinimumLongAmount(int $minimumLongAmount): static
    {
        $this->minimumLongAmount = $minimumLongAmount;

        return $this;
    }

    public function getMaxOpenIncompleteCards(): int
    {
        return $this->maxOpenIncompleteCards;
    }

    public function setMaxOpenIncompleteCards(int $maxOpenIncompleteCards): static
    {
        $this->maxOpenIncompleteCards = $maxOpenIncompleteCards;

        return $this;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touchUpdatedAt(): static
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this;
    }

    public function getUpdatedBy(): ?User
    {
        return $this->updatedBy;
    }

    public function setUpdatedBy(?User $updatedBy): static
    {
        $this->updatedBy = $updatedBy;

        return $this;
    }
}
