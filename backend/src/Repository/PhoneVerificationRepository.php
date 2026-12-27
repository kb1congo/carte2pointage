<?php

namespace App\Repository;

use App\Entity\PhoneVerification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PhoneVerification>
 */
class PhoneVerificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PhoneVerification::class);
    }

    public function findLatestForUser(User $user): ?PhoneVerification
    {
        return $this->findOneBy(['user' => $user], ['id' => 'DESC']);
    }
}
