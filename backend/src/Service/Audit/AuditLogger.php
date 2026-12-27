<?php

namespace App\Service\Audit;

use App\Entity\AuditLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

final class AuditLogger
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * @param array<string, mixed>|null $beforeData
     * @param array<string, mixed>|null $afterData
     */
    public function record(
        ?User $actor,
        string $action,
        string $entityType,
        ?string $entityId = null,
        ?array $beforeData = null,
        ?array $afterData = null,
    ): AuditLog {
        $request = $this->requestStack->getCurrentRequest();
        $ip = $request?->getClientIp();
        $userAgent = $request?->headers->get('User-Agent');

        if (null !== $userAgent) {
            $userAgent = substr($userAgent, 0, 512);
        }

        $log = new AuditLog($action, $entityType, $entityId, $actor, $beforeData, $afterData, $ip, $userAgent);
        $this->entityManager->persist($log);
        $this->entityManager->flush();

        return $log;
    }
}
