<?php

namespace App\Entity;

use App\Domain\Card\CardDate;
use App\Domain\Card\InstallmentSnapshot;
use App\Domain\Card\InstallmentStatus;
use App\Repository\InstallmentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InstallmentRepository::class)]
#[ORM\Table(name: 'installments')]
#[ORM\UniqueConstraint(name: 'uniq_installments_card_position', columns: ['card_id', 'position'])]
#[ORM\Index(name: 'idx_installments_card', columns: ['card_id'])]
class Installment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'installments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Card $card;

    #[ORM\Column]
    private int $position;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dueDate;

    #[ORM\Column(type: Types::BIGINT)]
    private int $amountDue;

    #[ORM\Column(type: Types::BIGINT)]
    private int $amountPaid = 0;

    #[ORM\Column(length: 20)]
    private string $status = InstallmentStatus::PENDING;

    public function __construct(Card $card, int $position, \DateTimeImmutable $dueDate, int $amountDue)
    {
        if ($position <= 0) {
            throw new \InvalidArgumentException('La position de l’échéance doit être strictement positive.');
        }
        if ($amountDue <= 0) {
            throw new \InvalidArgumentException('Le montant dû doit être strictement positif.');
        }

        $this->card = $card;
        $this->position = $position;
        $this->dueDate = CardDate::normalize($dueDate);
        $this->amountDue = $amountDue;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCard(): Card
    {
        return $this->card;
    }

    public function setCard(Card $card): static
    {
        $this->card = $card;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getDueDate(): \DateTimeImmutable
    {
        return $this->dueDate;
    }

    public function getAmountDue(): int
    {
        return $this->amountDue;
    }

    public function getAmountPaid(): int
    {
        return $this->amountPaid;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getRemainingAmount(): int
    {
        return $this->amountDue - $this->amountPaid;
    }

    public function isPaid(): bool
    {
        return $this->amountPaid === $this->amountDue;
    }

    public function applyPaidAmount(int $newAmountPaid): static
    {
        if ($newAmountPaid < 0 || $newAmountPaid > $this->amountDue) {
            throw new \InvalidArgumentException('Le montant payé doit être compris entre 0 et le montant dû.');
        }

        $this->amountPaid = $newAmountPaid;
        $this->status = InstallmentStatus::forAmounts($this->amountDue, $newAmountPaid);

        return $this;
    }

    public function snapshot(): InstallmentSnapshot
    {
        return new InstallmentSnapshot($this->position, $this->amountDue, $this->amountPaid);
    }
}
