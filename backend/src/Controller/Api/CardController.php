<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Exception\ApiException;
use App\Service\Card\CardService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api')]
final class CardController extends AbstractApiController
{
    public function __construct(
        private readonly CardService $cardService,
    ) {
    }

    #[Route('/cards/quote', name: 'api_cards_quote', methods: ['POST'])]
    public function quote(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $this->requireUser($user);
        $data = $this->decodeJson($request);

        $quote = $this->cardService->quote(
            $this->stringField($data, 'duration'),
            $this->stringField($data, 'frequency'),
            $this->requireIntField($data, 'requested_target_amount'),
        );

        return new JsonResponse(['quote' => $quote]);
    }

    #[Route('/cards', name: 'api_cards_create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $user = $this->requireUser($user);
        $data = $this->decodeJson($request);

        $card = $this->cardService->createCard(
            user: $user,
            duration: $this->stringField($data, 'duration'),
            frequency: $this->stringField($data, 'frequency'),
            requestedTargetAmount: $this->requireIntField($data, 'requested_target_amount'),
            termsVersion: $this->stringField($data, 'terms_version'),
            acceptTerms: ($data['accept_terms'] ?? null) === true,
            acceptAdjustedTarget: ($data['accept_adjusted_target'] ?? null) === true,
            acceptedTargetAmount: $this->requireIntField($data, 'accepted_target_amount'),
        );

        return new JsonResponse(['card' => $this->cardService->presentCard($card)], Response::HTTP_CREATED);
    }

    #[Route('/cards', name: 'api_cards_list', methods: ['GET'])]
    public function list(#[CurrentUser] ?User $user): JsonResponse
    {
        $user = $this->requireUser($user);
        $cards = array_map(
            fn ($card): array => $this->cardService->presentCard($card),
            $this->cardService->listCardsForUser($user),
        );

        return new JsonResponse(['cards' => $cards]);
    }

    #[Route('/cards/{id}', name: 'api_cards_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id, #[CurrentUser] ?User $user): JsonResponse
    {
        $user = $this->requireUser($user);
        $card = $this->cardService->getCardForUser($user, $id);

        return new JsonResponse(['card' => $this->cardService->presentCard($card)]);
    }

    #[Route('/cards/{id}/installments', name: 'api_cards_installments', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function installments(int $id, #[CurrentUser] ?User $user): JsonResponse
    {
        $user = $this->requireUser($user);
        $card = $this->cardService->getCardForUser($user, $id);
        $items = array_map(
            fn ($installment): array => $this->cardService->presentInstallment($installment),
            $this->cardService->listInstallments($card),
        );

        return new JsonResponse(['installments' => $items]);
    }

    #[Route('/cards/{id}/renewal-quote', name: 'api_cards_renewal_quote', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function renewalQuote(int $id, #[CurrentUser] ?User $user): JsonResponse
    {
        $user = $this->requireUser($user);
        $card = $this->cardService->getCardForUser($user, $id);

        return new JsonResponse(['renewal_quote' => $this->cardService->renewalQuote($card)]);
    }

    private function requireUser(?User $user): User
    {
        if (null === $user) {
            throw new ApiException(401, 'Authentification requise.');
        }

        return $user;
    }
}
