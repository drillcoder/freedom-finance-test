<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CurrencyRate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CurrencyRate>
 */
class CurrencyRateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CurrencyRate::class);
    }

    /**
     * @param CurrencyRate[] $entities
     */
    public function saveMultiple(array $entities): void
    {
        $entityManager = $this->getEntityManager();

        foreach ($entities as $entity) {
            $entityManager->persist($entity);
        }

        $entityManager->flush();
    }

    /**
     * @throws NonUniqueResultException
     */
    public function findByDateAndCurrency(\DateTimeInterface $date, string $currencyCode): ?CurrencyRate
    {
        return $this->createQueryBuilder('cr')
            ->where('cr.date = :date')
            ->andWhere('cr.currencyCode = :currencyCode')
            ->setParameter('date', $date->format('Y-m-d'))
            ->setParameter('currencyCode', $currencyCode)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @throws NonUniqueResultException
     * @throws NoResultException
     */
    public function hasRatesForDate(\DateTimeInterface $date): bool
    {
        $count = $this->createQueryBuilder('cr')
            ->select('COUNT(cr.id)')
            ->where('cr.date = :date')
            ->setParameter('date', $date->format('Y-m-d'))
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }
}
