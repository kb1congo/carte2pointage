<?php

namespace App\Controller\Api;

use App\Domain\Payment\WebhookEventStatus;
use App\Entity\WebhookEvent;
use App\Exception\ApiException;
use App\Provider\Payment\PaymentProviderInterface;
use App\Repository\WebhookEventRepository;
use App\Service\Payment\PaymentConfirmationService;
use App\Service\Payment\PaymentRateLimiter;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Webhook MTN MoMo — route publique (hors JWT), rate-limitée.
 *
 * Le callback seul ne crédite jamais : il est journalisé, dédupliqué, puis
 * le statut est relu auprès du fournisseur avant toute confirmation (D-038).
 */
#[Route('/api/webhooks/mtn')]
final class PaymentWebhookController extends AbstractApiController
{
    private const PROVIDER = 'mtn';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WebhookEventRepository $events,
        private readonly PaymentProviderInterface $provider,
        private readonly PaymentConfirmationService $confirmation,
        private readonly PaymentRateLimiter $rateLimiter,
    ) {
    }

    #[Route('', name: 'api_webhooks_mtn', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $this->rateLimiter->consume('payment_webhook', $request->getClientIp() ?? 'unknown');

        $content = $request->getContent();
        try {
            $payload = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ApiException(400, 'Corps JSON invalide.');
        }
        if (!is_array($payload)) {
            throw new ApiException(400, 'Corps JSON invalide.');
        }

        $reference = $this->extractReference($payload);
        if (null === $reference) {
            throw new ApiException(400, 'Référence de paiement absente du callback.');
        }

        // Déduplication : un callback rejoué est ignoré sans nouvel effet.
        $dedupKey = hash('sha256', $content);
        $event = new WebhookEvent(
            provider: self::PROVIDER,
            dedupKey: $dedupKey,
            payload: $payload,
            externalEventId: $this->extractEventId($payload),
        );

        $this->entityManager->persist($event);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            $this->entityManager->clear();

            return new JsonResponse(['received' => true, 'duplicate' => true]);
        }

        // Revérification auprès du fournisseur : jamais de crédit sur le
        // contenu du callback seul.
        try {
            $status = $this->provider->getCollectionStatus($reference);
        } catch (\Throwable $exception) {
            $event->markProcessed(WebhookEventStatus::FAILED, null, null, $exception->getMessage());
            $this->entityManager->flush();

            // La réconciliation rattrapera le paiement ; on accuse réception
            // pour éviter une tempête de rejeux côté MTN.
            return new JsonResponse(['received' => true, 'verified' => false]);
        }

        $result = $this->confirmation->confirm($status, $event);

        $eventStatus = match ($result->outcome) {
            \App\Service\Payment\ConfirmationResult::ANOMALY => WebhookEventStatus::ANOMALY,
            \App\Service\Payment\ConfirmationResult::CONFIRMED,
            \App\Service\Payment\ConfirmationResult::ALREADY_CONFIRMED,
            \App\Service\Payment\ConfirmationResult::PENDING,
            \App\Service\Payment\ConfirmationResult::FAILED,
            \App\Service\Payment\ConfirmationResult::EXPIRED => WebhookEventStatus::PROCESSED,
            default => WebhookEventStatus::IGNORED,
        };
        $event->markProcessed(
            $eventStatus,
            $result->payment?->getPaymentIntent(),
            $result->payment,
            $result->anomalyReason,
        );
        $this->entityManager->flush();

        return new JsonResponse([
            'received' => true,
            'outcome' => $result->outcome,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function extractReference(array $payload): ?string
    {
        foreach (['referenceId', 'reference_id', 'externalId', 'external_id'] as $key) {
            $value = $payload[$key] ?? null;
            if (is_string($value) && '' !== trim($value)) {
                return trim($value);
            }
        }

        $data = $payload['data'] ?? null;
        if (is_array($data)) {
            foreach (['referenceId', 'reference_id'] as $key) {
                $value = $data[$key] ?? null;
                if (is_string($value) && '' !== trim($value)) {
                    return trim($value);
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function extractEventId(array $payload): ?string
    {
        foreach (['eventId', 'event_id', 'id'] as $key) {
            $value = $payload[$key] ?? null;
            if ((is_string($value) || is_int($value)) && '' !== trim((string) $value)) {
                return mb_substr((string) $value, 0, 200);
            }
        }

        return null;
    }
}
