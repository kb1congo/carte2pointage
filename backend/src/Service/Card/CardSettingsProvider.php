<?php

declare(strict_types=1);

namespace App\Service\Card;

use App\Domain\Card\CardScheduleRules;
use App\Entity\CardSettings;
use App\Repository\CardSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;

final class CardSettingsProvider
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CardSettingsRepository $repository,
    ) {
    }

    public function current(): CardSettings
    {
        $settings = $this->repository->find(CardSettings::SINGLETON_ID);
        if (null === $settings) {
            $settings = new CardSettings();
            $this->entityManager->persist($settings);
            $this->entityManager->flush();
        }

        return $settings;
    }

    public function minimumForDuration(string $duration): int
    {
        $settings = $this->current();

        return CardScheduleRules::isWeekDuration($duration)
            ? $settings->getMinimumWeeklyAmount()
            : $settings->getMinimumLongAmount();
    }
}
