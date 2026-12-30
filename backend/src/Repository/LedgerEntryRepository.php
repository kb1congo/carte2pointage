<?php

namespace App\Repository;

use App\Entity\LedgerEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LedgerEntry>
 */
class LedgerEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LedgerEntry::class);
    }

    /**
     * Solde net (crédits - débits) d'un compte.
     */
    public function netBalance(int $accountId): int
    {
        $connection = $this->getEntityManager()->getConnection();

        return (int) $connection->fetchOne(
            'SELECT COALESCE(SUM(CASE WHEN direction = \'credit\' THEN amount ELSE 0 END), 0)
                    - COALESCE(SUM(CASE WHEN direction = \'debit\' THEN amount ELSE 0 END), 0)
             FROM ledger_entries
             WHERE account_id = ?',
            [$accountId],
        );
    }

    /**
     * @return list<array{transaction_ref: string, direction: string, total: int}>
     */
    public function totalsByTransaction(): array
    {
        $connection = $this->getEntityManager()->getConnection();

        return $connection->fetchAllAssociative(
            'SELECT transaction_ref, direction, SUM(amount) AS total
             FROM ledger_entries
             GROUP BY transaction_ref, direction
             ORDER BY transaction_ref, direction',
        );
    }

    public function countBySourceTypeAndSourceId(string $sourceType, string $sourceId): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->andWhere('e.sourceType = :type')
            ->andWhere('e.sourceId = :sourceId')
            ->setParameter('type', $sourceType)
            ->setParameter('sourceId', $sourceId)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
