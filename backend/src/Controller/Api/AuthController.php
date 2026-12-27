<?php

namespace App\Controller\Api;

use App\Dto\LoginRequest;
use App\Dto\RegisterRequest;
use App\Dto\ResendOtpRequest;
use App\Dto\VerifyOtpRequest;
use App\Entity\User;
use App\Exception\ApiException;
use App\Service\Auth\AuthRateLimiter;
use App\Service\Auth\AuthService;
use App\Service\Auth\PhoneNormalizer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api')]
final class AuthController extends AbstractApiController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly AuthRateLimiter $rateLimiter,
        private readonly PhoneNormalizer $phoneNormalizer,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('/auth/register', name: 'api_auth_register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        $data = $this->decodeJson($request);
        $dto = new RegisterRequest();
        $dto->name = $this->stringField($data, 'name');
        $dto->phone = $this->stringField($data, 'phone');
        $dto->password = $this->stringField($data, 'password');
        $this->validate($dto, $this->validator);

        $phone = $this->phoneNormalizer->normalize($dto->phone);
        $this->rateLimiter->consume('register', $phone);
        $this->authService->register($dto->name, $phone, $dto->password);

        return new JsonResponse([
            'message' => 'Inscription enregistrée. Vérifiez votre téléphone avec le code reçu par SMS.',
        ], Response::HTTP_CREATED);
    }

    #[Route('/auth/verify-otp', name: 'api_auth_verify_otp', methods: ['POST'])]
    public function verifyOtp(Request $request): JsonResponse
    {
        $data = $this->decodeJson($request);
        $dto = new VerifyOtpRequest();
        $dto->phone = $this->stringField($data, 'phone');
        $dto->code = $this->stringField($data, 'code');
        $this->validate($dto, $this->validator);

        $phone = $this->phoneNormalizer->normalize($dto->phone);
        $this->rateLimiter->consume('verify_otp', $phone);
        $this->authService->verifyOtp($phone, $dto->code);

        return new JsonResponse(['message' => 'Numéro de téléphone vérifié.']);
    }

    #[Route('/auth/resend-otp', name: 'api_auth_resend_otp', methods: ['POST'])]
    public function resendOtp(Request $request): JsonResponse
    {
        $data = $this->decodeJson($request);
        $dto = new ResendOtpRequest();
        $dto->phone = $this->stringField($data, 'phone');
        $this->validate($dto, $this->validator);

        $phone = $this->phoneNormalizer->normalize($dto->phone);
        $this->rateLimiter->consume('resend_otp', $phone);
        $this->authService->resendOtp($phone);

        return new JsonResponse([
            'message' => 'Si un compte non vérifié existe pour ce numéro, un nouveau code a été envoyé.',
        ]);
    }

    #[Route('/auth/login', name: 'api_auth_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $data = $this->decodeJson($request);
        $dto = new LoginRequest();
        $dto->phone = $this->stringField($data, 'phone');
        $dto->password = $this->stringField($data, 'password');
        $this->validate($dto, $this->validator);

        $phone = $this->phoneNormalizer->normalize($dto->phone);
        $this->rateLimiter->consume('login', $phone);
        $result = $this->authService->login($phone, $dto->password);

        return new JsonResponse([
            'token' => $result['token'],
            'token_type' => $result['token_type'],
            'expires_in' => $result['expires_in'],
            'user' => $this->userPayload($result['user']),
        ]);
    }

    #[Route('/auth/logout', name: 'api_auth_logout', methods: ['POST'])]
    public function logout(): Response
    {
        return new Response('', Response::HTTP_NO_CONTENT);
    }

    #[Route('/me', name: 'api_me', methods: ['GET'])]
    public function me(#[CurrentUser] ?User $user): JsonResponse
    {
        if (null === $user) {
            throw new ApiException(401, 'Authentification requise.');
        }

        return new JsonResponse(['user' => $this->userPayload($user)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->getId(),
            'name' => $user->getName(),
            'phone' => $user->getPhone(),
            'roles' => $user->getRoles(),
            'phone_verified' => $user->isVerified(),
            'status' => $user->getStatus(),
            'created_at' => $user->getCreatedAt()->format(\DATE_ATOM),
        ];
    }
}
