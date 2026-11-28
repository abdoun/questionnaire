<?php

namespace App\Service;

use App\Entity\Users;
use Doctrine\Persistence\ManagerRegistry;

class UserDeletionService
{
    public function __construct(private ManagerRegistry $doctrine)
    {
    }

    /**
     * Delete a user together with everything they own: questionnaires, their
     * steps, questions, suggestions and submitted answers. The FK constraints
     * on those tables have no ON DELETE CASCADE, so children must go first.
     */
    public function delete(Users $user): void
    {
        $entityManager = $this->doctrine->getManager();

        $entityManager->wrapInTransaction(function () use ($entityManager, $user): void {
            $questionnaireIds = $entityManager->createQuery(
                'SELECT q.id FROM App\Entity\Questionnaires q WHERE q.user = :user'
            )->setParameter('user', $user)->getSingleColumnResult();

            if ($questionnaireIds === []) {
                $entityManager->remove($user);
                $entityManager->flush();

                return;
            }

            $stepIds = $entityManager->createQuery(
                'SELECT s.id FROM App\Entity\Steps s WHERE s.questionnaire IN (:ids)'
            )->setParameter('ids', $questionnaireIds)->getSingleColumnResult();

            $questionIds = [];
            if ($stepIds !== []) {
                $questionIds = $entityManager->createQuery(
                    'SELECT q.id FROM App\Entity\Questions q WHERE q.step IN (:ids)'
                )->setParameter('ids', $stepIds)->getSingleColumnResult();
            }

            if ($questionIds !== []) {
                $entityManager->createQuery(
                    'DELETE FROM App\Entity\Answers a WHERE a.question IN (:ids)'
                )->setParameter('ids', $questionIds)->execute();

                $entityManager->createQuery(
                    'DELETE FROM App\Entity\Suggestions s WHERE s.question IN (:ids)'
                )->setParameter('ids', $questionIds)->execute();

                $entityManager->createQuery(
                    'DELETE FROM App\Entity\Questions q WHERE q.id IN (:ids)'
                )->setParameter('ids', $questionIds)->execute();
            }

            if ($stepIds !== []) {
                $entityManager->createQuery(
                    'DELETE FROM App\Entity\Steps s WHERE s.id IN (:ids)'
                )->setParameter('ids', $stepIds)->execute();
            }

            $entityManager->createQuery(
                'DELETE FROM App\Entity\Questionnaires q WHERE q.id IN (:ids)'
            )->setParameter('ids', $questionnaireIds)->execute();

            $entityManager->remove($user);
            $entityManager->flush();
        });
    }
}
