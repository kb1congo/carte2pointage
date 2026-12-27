<?php

namespace App\Service\Auth;

use App\Entity\PhoneVerification;
use App\Entity\User;
use App\Exception\ApiException;
use App\Provider\Sms\SmsSenderInterface;
use App\Repository\PhoneVerificationRepository;
use App\Repository\UserRepository;
use App\Security\JwtTokenService;
use App\Service\Audit\AuditLogger;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly PhoneVerificationRepository $verifications,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly SmsSenderInterface $smsSender,
        private readonly OtpService $otp,
        private readonly PhoneNormalizer $phoneNormalizer,
        private readonly JwtTokenService $jwt,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function register(string $name, string $phone, string $password): User
    {
        $phone = $this->phoneNormalizer->normalize($phone);
        $name = trim($name);

        if (strlen($name) < 2) {
            throw new ApiException(422, 'Le nom doit contenir au moins 2 caractères.');
        }
        if (strlen($password) < 8) {
            throw new ApiException(422, 'Le mot de passe doit contenir au moins 8 caractères.');
        }

        $existing = $this->users->findOneByPhone($phone);
        if (null !== $existing) {
            if ($existing->isVerified()) {
                throw new ApiException(409, 'Un compte existe déjà avec ce numéro de téléphone.');
            }

            throw new ApiException(409, 'Un compte non vérifié existe déjà pour ce numéro. Demandez un nouveau code.');
        }

        $user = (new User())
            ->setName($name)
            ->setPhone($phone)
            ->setRoles(['ROLE_USER'])
            ->setStatus(User::STATUS_ACTIVE);

        $user->setPassword($this->passwordHasher->hashPassword($user, $password));

        $this->entityManager->persist($user);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ApiException(409, 'Un compte existe déjà avec ce numéro de téléphone.');
        }

        $this->createAndSendOtp($user);
        $this->auditLogger->record($user, 'user.registered', 'user', (string) $user->getId(), null, [
            'name' => $user->getName(),
            'phone' => $user->getPhone(),
        ]);

        return $user;
    }

    public function resendOtp(string $phone): void
    {
        $phone = $this->phoneNormalizer->normalize($phone);
        $user = $this->users->findOneByPhone($phone);

        if (null === $user || $user->isVerified()) {
            return;
        }

        $this->createAndSendOtp($user);
    }

    public function verifyOtp(string $phone, string $code): void
    {
        $phone = $this->phoneNormalizer->normalize($phone);
        $user = $this->users->findOneByPhone($phone);

        if (null === $user) {
            throw new ApiException(400, 'Code invalide ou expiré.');
        }

        if ($user->isVerified()) {
            throw new ApiException(400, 'Ce numéro est déjà vérifié.');
        }

        $verification = $this->verifications->findLatestForUser($user);
        if (null === $verification || null !== $verification->getValidatedAt()) {
            throw new ApiException(400, 'Code invalide ou expiré.');
        }

        if ($verification->isExpired()) {
            throw new ApiException(400, 'Code expiré. Demandez un nouveau code.');
        }

        if ($verification->getAttempts() >= OtpService::MAX_ATTEMPTS) {
            throw new ApiException(429, 'Trop de tentatives. Demandez un nouveau code.');
        }

        if (!$this->otp->verify($code, $verification->getCodeHash())) {
            $verification->incrementAttempts();
            $this->entityManager->flush();

            throw new ApiException(400, 'Code incorrect.');
        }

        $verification->markValidated();
        $user->setPhoneVerifiedAt(new \DateTimeImmutable());
        $this->entityManager->flush();

        $this->auditLogger->record($user, 'user.phone_verified', 'user', (string) $user->getId());
    }

    /**
     * @return array{token: string, token_type: string, expires_in: int, user: User}
     */
    public function login(string $phone, string $password): array
    {
        $phone = $this->phoneNormalizer->normalize($phone);
        $user = $this->users->findOneByPhone($phone);

        if (null === $user || !$this->passwordHasher->isPasswordValid($user, $password)) {
            throw new ApiException(401, 'Identifiants invalides.');
        }

        if (!$user->isVerified()) {
            throw new ApiException(403, 'Numéro de téléphone non vérifié.');
        }

        if (!$user->isActive()) {
            throw new ApiException(403, 'Ce compte est désactivé.');
        }

        return [
            'token' => $this->jwt->issue($user),
            'token_type' => 'Bearer',
            'expires_in' => $this->jwt->getTtl(),
            'user' => $user,
        ];
    }

    private function createAndSendOtp(User $user): void
    {
        $code = $this->otp->generateCode();
        $verification = new PhoneVerification($user, $this->otp->hash($code), $this->otp->expiresAt());
        $this->entityManager->persist($verification);
        $this->entityManager->flush();

        $this->smsSender->send(
            $user->getPhone(),
            sprintf('Votre code de vérification Carte de Pointage est : %s. Valable %d minutes.', $code, OtpService::TTL_MINUTES),
        );
    }
}
