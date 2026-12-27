<?php

declare(strict_types=1);

namespace App\Service\Card;

use App\Domain\Card\CardDate;
use App\Domain\Card\CardOrigin;
use App\Domain\Card\CardQuoteCalculator;
use App\Domain\Card\CardScheduleRules;
use App\Domain\Card\InvalidCardRuleException;
use App\Domain\Card\RenewalCalculator;
use App\Domain\Card\ScheduleCalculator;
use App\Entity\Card;
use App\Entity\CardSettings;
use App\Entity\Installment;
use App\Entity\TermsVersion;
use App\Entity\User;
use App\Exception\ApiException;
use App\Repository\CardRepository;
use App\Repository\InstallmentRepository;
use App\Service\Audit\AuditLogger;
use App\Service\Terms\TermsService;
use Doctrine\ORM\EntityManagerInterface;

final class CardService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CardRepository $cards,
        private readonly InstallmentRepository $installments,
        private readonly CardSettingsProvider $settingsProvider,
        private readonly TermsService $termsService,
        private readonly ScheduleCalculator $scheduleCalculator,
        private readonly CardQuoteCalculator $quoteCalculator,
        private readonly RenewalCalculator $renewalCalculator,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function quote(string $duration, string $frequency, int $requestedTargetAmount): array
    {
        try {
            return $this->buildQuote(
                $duration,
                $frequency,
                $requestedTargetAmount,
                CardDate::today(),
                $this->settingsProvider->current(),
            );
        } catch (InvalidCardRuleException $exception) {
            throw new ApiException(422, $exception->getMessage(), $exception->details);
        }
    }

    public function createCard(
        User $user,
        string $duration,
        string $frequency,
        int $requestedTargetAmount,
        string $termsVersion,
        bool $acceptTerms,
        bool $acceptAdjustedTarget,
        int $acceptedTargetAmount,
    ): Card {
        if (!$acceptAdjustedTarget) {
            throw new ApiException(
                422,
                'Vous devez accepter explicitement l’objectif final ajusté.',
                [],
                'TARGET_NOT_ACCEPTED',
            );
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $userId = $user->getId();
            if (null === $userId) {
                throw new ApiException(401, 'Authentification requise.');
            }

            $connection->executeQuery('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);

            $terms = $this->termsService->requireCurrentForAcceptance($termsVersion, $acceptTerms);

            $settings = $this->settingsProvider->current();
            $startDate = CardDate::today();

            try {
                $quote = $this->buildQuote($duration, $frequency, $requestedTargetAmount, $startDate, $settings);
            } catch (InvalidCardRuleException $exception) {
                throw new ApiException(422, $exception->getMessage(), $exception->details);
            }

            if ($quote['target_amount'] !== $acceptedTargetAmount) {
                throw new ApiException(
                    409,
                    'L’objectif final a changé. Veuillez accepter la nouvelle offre.',
                    ['quote' => $quote],
                    'TARGET_CHANGED',
                );
            }

            $openCards = $this->cards->countOpenIncompleteForUser($user);
            if ($openCards >= $settings->getMaxOpenIncompleteCards()) {
                throw new ApiException(
                    409,
                    sprintf(
                        'Vous avez atteint la limite de %d cartes ouvertes non complètes.',
                        $settings->getMaxOpenIncompleteCards(),
                    ),
                    ['max_open_incomplete_cards' => $settings->getMaxOpenIncompleteCards()],
                    'CARD_LIMIT_REACHED',
                );
            }

            try {
                $schedule = $this->scheduleCalculator->calculate($duration, $frequency, $startDate);
            } catch (InvalidCardRuleException $exception) {
                throw new ApiException(422, $exception->getMessage(), $exception->details);
            }

            $acceptedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $card = new Card(
                user: $user,
                termsVersion: $terms,
                origin: CardOrigin::INITIAL,
                durationType: $duration,
                frequency: $frequency,
                installmentCount: $quote['installment_count'],
                installmentAmount: $quote['installment_amount'],
                baseTargetAmount: $quote['base_target_amount'],
                carriedAmount: 0,
                requestedTargetAmount: $quote['requested_target_amount'],
                acceptedTargetAmount: $acceptedTargetAmount,
                startDate: $startDate,
                endDate: $schedule->endDate,
                acceptedAt: $acceptedAt,
            );

            foreach ($schedule->dueDates as $index => $dueDate) {
                $card->addInstallment(new Installment($card, $index + 1, $dueDate, $quote['installment_amount']));
            }

            $this->entityManager->persist($card);
            $this->entityManager->flush();

            $this->auditLogger->record(
                $user,
                'card.created',
                'card',
                (string) $card->getId(),
                null,
                [
                    'duration_type' => $card->getDurationType(),
                    'frequency' => $card->getFrequency(),
                    'requested_target_amount' => $card->getRequestedTargetAmount(),
                    'accepted_target_amount' => $card->getAcceptedTargetAmount(),
                    'installment_count' => $card->getInstallmentCount(),
                    'installment_amount' => $card->getInstallmentAmount(),
                    'target_amount' => $card->getTargetAmount(),
                    'terms_version' => $terms->getVersion(),
                ],
            );

            $connection->commit();

            return $card;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            if (!$exception instanceof ApiException) {
                $this->entityManager->close();
            }

            throw $exception;
        }
    }

    /**
     * @return list<Card>
     */
    public function listCardsForUser(User $user): array
    {
        return $this->cards->findByUserOrdered($user);
    }

    public function getCardForUser(User $user, int $cardId): Card
    {
        $card = $this->cards->find($cardId);
        if (null === $card || $card->getUser()->getId() !== $user->getId()) {
            throw new ApiException(404, 'Carte introuvable.');
        }

        return $card;
    }

    /**
     * @return list<Installment>
     */
    public function listInstallments(Card $card): array
    {
        return $this->installments->findByCardOrdered($card);
    }

    /**
     * @return array<string, mixed>
     */
    public function renewalQuote(Card $card): array
    {
        $today = CardDate::today();
        $installmentSnapshots = [];
        foreach ($this->listInstallments($card) as $installment) {
            $installmentSnapshots[] = $installment->snapshot();
        }

        $eligibility = $this->renewalCalculator->eligibility(
            $card->getStatus(),
            $card->getEndDate(),
            $today,
        );

        if (!$eligibility->eligible) {
            throw new ApiException(
                422,
                'Renouvellement impossible : '.implode(' ', $eligibility->reasons),
                ['reasons' => $eligibility->reasons],
                'RENEWAL_NOT_ELIGIBLE',
            );
        }

        try {
            $quote = $this->renewalCalculator->calculate(
                oldOrigin: $card->getOrigin(),
                oldStatus: $card->getStatus(),
                oldEndDate: $card->getEndDate(),
                installments: $installmentSnapshots,
                carriedOldAmount: $card->getCarriedAmount(),
                creditOldAmount: $card->getCreditBalance(),
                effectiveDate: $today,
            );
        } catch (InvalidCardRuleException $exception) {
            throw new ApiException(422, $exception->getMessage(), $exception->details);
        }

        return [
            'eligible' => true,
            'effective_date' => CardDate::format($quote->effectiveDate),
            'old_card' => [
                'id' => $card->getId(),
                'origin' => $card->getOrigin(),
                'status' => $card->getStatus(),
                'end_date' => CardDate::format($card->getEndDate()),
                'paid_amount' => $quote->paidOldAmount,
                'carried_amount' => $quote->carriedOldAmount,
                'credit_balance' => $card->getCreditBalance(),
            ],
            'basis_amount' => $quote->basisAmount,
            'fee_rate_basis_points' => $quote->feeRateBasisPoints,
            'fee_rate_label' => $this->formatRate($quote->feeRateBasisPoints),
            'fee_amount' => $quote->feeAmount,
            'carried_new_amount' => $quote->carriedNewAmount,
            'base_target_amount' => $quote->baseNewAmount,
            'target_amount' => $quote->targetNewAmount,
            'remaining_to_save_amount' => $quote->baseNewAmount,
            'installment_count' => $card->getInstallmentCount(),
            'installment_amount' => $card->getInstallmentAmount(),
            'credit_transferred_amount' => $quote->creditTransferredAmount,
            'total_value_at_term_amount' => $quote->totalValueAtTermAmount,
            'duration_type' => $card->getDurationType(),
            'frequency' => $card->getFrequency(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCard(Card $card): array
    {
        $installments = $this->listInstallments($card);
        $totalPaid = 0;
        $paidCount = 0;
        foreach ($installments as $installment) {
            $totalPaid += $installment->getAmountPaid();
            if ($installment->isPaid()) {
                ++$paidCount;
            }
        }

        return [
            'id' => $card->getId(),
            'origin' => $card->getOrigin(),
            'parent_card_id' => $card->getParentCard()?->getId(),
            'duration_type' => $card->getDurationType(),
            'duration_label' => CardScheduleRules::durationLabel($card->getDurationType()),
            'frequency' => $card->getFrequency(),
            'requested_target_amount' => $card->getRequestedTargetAmount(),
            'installment_count' => $card->getInstallmentCount(),
            'installment_amount' => $card->getInstallmentAmount(),
            'base_target_amount' => $card->getBaseTargetAmount(),
            'carried_amount' => $card->getCarriedAmount(),
            'target_amount' => $card->getTargetAmount(),
            'accepted_target_amount' => $card->getAcceptedTargetAmount(),
            'credit_balance' => $card->getCreditBalance(),
            'total_paid_amount' => $totalPaid,
            'remaining_to_save_amount' => $card->getBaseTargetAmount() - $totalPaid,
            'paid_installments_count' => $paidCount,
            'start_date' => CardDate::format($card->getStartDate()),
            'end_date' => CardDate::format($card->getEndDate()),
            'status' => $card->getStatus(),
            'terms_version' => $card->getTermsVersion()->getVersion(),
            'terms_accepted_at' => $card->getAcceptedAt()->format(\DATE_ATOM),
            'last_confirmed_payment_at' => $card->getLastConfirmedPaymentAt()?->format(\DATE_ATOM),
            'dormant_at' => $card->getDormantAt()?->format(\DATE_ATOM),
            'created_at' => $card->getCreatedAt()->format(\DATE_ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentInstallment(Installment $installment): array
    {
        return [
            'id' => $installment->getId(),
            'position' => $installment->getPosition(),
            'due_date' => CardDate::format($installment->getDueDate()),
            'amount_due' => $installment->getAmountDue(),
            'amount_paid' => $installment->getAmountPaid(),
            'remaining_amount' => $installment->getRemainingAmount(),
            'status' => $installment->getStatus(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildQuote(
        string $duration,
        string $frequency,
        int $requestedTargetAmount,
        \DateTimeImmutable $startDate,
        CardSettings $settings,
    ): array {
        if ($requestedTargetAmount <= 0) {
            throw new InvalidCardRuleException('L’objectif demandé doit être un entier strictement positif.');
        }

        $schedule = $this->scheduleCalculator->calculate($duration, $frequency, $startDate);
        $installmentCount = $schedule->count();
        $minimum = CardScheduleRules::isWeekDuration($duration)
            ? $settings->getMinimumWeeklyAmount()
            : $settings->getMinimumLongAmount();

        if ($requestedTargetAmount < $minimum) {
            $minimumQuote = $this->quoteCalculator->calculate($minimum, $installmentCount);

            throw new ApiException(
                422,
                sprintf(
                    'L’objectif demandé de %d XAF est inférieur au minimum de %d XAF pour une durée de %s.',
                    $requestedTargetAmount,
                    $minimum,
                    CardScheduleRules::durationLabel($duration),
                ),
                [
                    'minimum_amount' => $minimum,
                    'requested_target_amount' => $requestedTargetAmount,
                    'installment_count' => $installmentCount,
                    'minimum_offer' => [
                        'requested_target_amount' => $minimum,
                        'installment_amount' => $minimumQuote->installmentAmount,
                        'base_target_amount' => $minimumQuote->baseTargetAmount,
                        'target_amount' => $minimumQuote->targetAmount,
                        'difference' => $minimumQuote->difference,
                    ],
                ],
                'BELOW_MINIMUM',
            );
        }

        $quote = $this->quoteCalculator->calculate($requestedTargetAmount, $installmentCount);

        return [
            'duration' => $duration,
            'duration_label' => CardScheduleRules::durationLabel($duration),
            'frequency' => $frequency,
            'start_date' => CardDate::format($schedule->startDate),
            'end_date' => CardDate::format($schedule->endDate),
            'due_dates' => array_map(static fn (\DateTimeImmutable $date): string => CardDate::format($date), $schedule->dueDates),
            'minimum_amount' => $minimum,
            'minimum_respected' => true,
            'requested_target_amount' => $quote->requestedTargetAmount,
            'installment_count' => $quote->installmentCount,
            'installment_amount' => $quote->installmentAmount,
            'base_target_amount' => $quote->baseTargetAmount,
            'carried_amount' => $quote->carriedAmount,
            'target_amount' => $quote->targetAmount,
            'difference' => $quote->difference,
            'rounding_explanation' => sprintf(
                'Chaque échéance est arrondie au franc supérieur : %d échéances de %d XAF donnent un objectif final de %d XAF.',
                $quote->installmentCount,
                $quote->installmentAmount,
                $quote->targetAmount,
            ),
        ];
    }

    private function formatRate(int $basisPoints): string
    {
        if (0 === $basisPoints % 100) {
            return intdiv($basisPoints, 100).' %';
        }

        return rtrim(rtrim(number_format($basisPoints / 100, 2, ',', ''), '0'), ',').' %';
    }
}
