<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Exception\ApiException;
use App\Service\Payment\PaymentService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api')]
final class PaymentController extends AbstractApiController
{
    public function __construct(
        private readonly PaymentService $payments,
    ) {
    }

    /**
     * Initie un paiement MTN (option A). La réponse positive du fournisseur
     * n'est qu'une acceptation de la demande : aucun crédit avant
     * confirmation (D-038).
     */
    #[Route('/cards/{id}/payments', name: 'api_payments_create', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function create(int $id, Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $user = $this->requireUser($user);
        $data = $this->decodeJson($request);

        $idempotencyKey = trim((string) $request->headers->get('Idempotency-Key', ''));
        if ('' === $idempotencyKey) {
            $idempotencyKey = $this->stringField($data, 'idempotency_key');
        }

        $payment = $this->payments->initiatePayment(
            user: $user,
            cardId: $id,
            amount: $this->requireIntField($data, 'amount'),
            idempotencyKey: '' !== $idempotencyKey ? $idempotencyKey : null,
        );

        return new JsonResponse(['payment' => $this->payments->presentPayment($payment)], Response::HTTP_CREATED);
    }

    #[Route('/payments/{id}', name: 'api_payments_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id, #[CurrentUser] ?User $user): JsonResponse
    {
        $user = $this->requireUser($user);
        $payment = $this->payments->getPaymentForUser($user, $id);

        return new JsonResponse(['payment' => $this->payments->presentPayment($payment)]);
    }

    private function requireUser(?User $user): User
    {
        if (null === $user) {
            throw new ApiException(401, 'Authentification requise.');
        }

        return $user;
    }
}
