<?php

namespace App\Controller\Api;

use App\Exception\ApiException;
use App\Service\Terms\TermsService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class TermsController extends AbstractApiController
{
    public function __construct(
        private readonly TermsService $termsService,
    ) {
    }

    #[Route('/terms/current', name: 'api_terms_current', methods: ['GET'])]
    public function current(): JsonResponse
    {
        $terms = $this->termsService->current();
        if (null === $terms) {
            throw new ApiException(404, 'Aucune version des conditions générales d’utilisation n’est publiée.');
        }

        return new JsonResponse($this->termsService->present($terms));
    }
}
