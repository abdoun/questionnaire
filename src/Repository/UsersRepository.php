<?php

namespace App\Repository;

use App\Entity\Users;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Users|null find($id, $lockMode = null, $lockVersion = null)
 * @method Users|null findOneBy(array $criteria, array $orderBy = null)
 * @method Users[]    findAll()
 * @method Users[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class UsersRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Users::class);
    }

    /**
     * Accounts whose latest known login (or creation, for accounts that never
     * logged in) is older than the cutoff. Admin accounts and accounts without
     * any timestamp are excluded: they must be reviewed manually.
     *
     * @return Users[]
     */
    public function findInactiveSince(\DateTimeInterface $cutoff): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.level != :admin')
            ->andWhere(
                '(u.lastLoginAt IS NOT NULL AND u.lastLoginAt < :cutoff)'
                .' OR (u.lastLoginAt IS NULL AND u.createdAt IS NOT NULL AND u.createdAt < :cutoff)'
            )
            ->setParameter('admin', 'admin')
            ->setParameter('cutoff', $cutoff)
            ->orderBy('u.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    // /**
    //  * @return Users[] Returns an array of Users objects
    //  */
    /*
    public function findByExampleField($value)
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.exampleField = :val')
            ->setParameter('val', $value)
            ->orderBy('u.id', 'ASC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }
    */

    /*
    public function findOneBySomeField($value): ?Users
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
}
