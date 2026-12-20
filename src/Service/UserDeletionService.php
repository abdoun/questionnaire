<?php

namespace App\Service;

use App\Entity\Users;
use Doctrine\Persistence\ManagerRegistry;

class UserDeletionService
{
    public function __construct(
        private ManagerRegistry $doctrine,
        private PersonalDataCleanup $personalDataCleanup,
    ) {
    }

    /**
     * Delete a user together with everything they own: questionnaires, their
     * steps, questions, suggestions and submitted answers. Participant records
     * are removed when they belong to the account's email address or when they
     * no longer have any answers. The FK constraints on those tables have no
     * ON DELETE CASCADE, so children must go first.
     *
     * This application stores no uploaded files, attachments or profile
     * images, so there is nothing to remove from the filesystem apart from
     * sessions and logs.
     */
    public function delete(Users $user): void
    {
        $username = (string) $user->getUsername();
        $email = $user->getEmail();

        $entityManager = $this->doctrine->getManager();

        $entityManager->wrapInTransaction(function () use ($entityManager, $user, $email): void {
            $questionnaireIds = $entityManager->createQuery(
                'SELECT q.id FROM App\Entity\Questionnaires q WHERE q.user = :user'
            )->setParameter('user', $user)->getSingleColumnResult();

            if ($questionnaireIds !== []) {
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
            }

            // Participation records are not linked to the account by a foreign
            // key, so the account email is the only available link.
            if ($email !== null && $email !== '') {
                $attenderIds = $entityManager->createQuery(
                    'SELECT a.id FROM App\Entity\Attenders a WHERE LOWER(a.email) = :email'
                )->setParameter('email', strtolower($email))->getSingleColumnResult();

                if ($attenderIds !== []) {
                    $entityManager->createQuery(
                        'DELETE FROM App\Entity\Answers a WHERE a.attender IN (:ids)'
                    )->setParameter('ids', $attenderIds)->execute();

                    $entityManager->createQuery(
                        'DELETE FROM App\Entity\Attenders a WHERE a.id IN (:ids)'
                    )->setParameter('ids', $attenderIds)->execute();
                }
            }

            // Participant records without any remaining answer serve no
            // purpose and still contain a name and email address.
            $orphanAttenderIds = $entityManager->createQuery(
                'SELECT a.id FROM App\Entity\Attenders a WHERE a.answer IS EMPTY'
            )->getSingleColumnResult();

            if ($orphanAttenderIds !== []) {
                $entityManager->createQuery(
                    'DELETE FROM App\Entity\Attenders a WHERE a.id IN (:ids)'
                )->setParameter('ids', $orphanAttenderIds)->execute();
            }

            $entityManager->remove($user);
            $entityManager->flush();
        });

        // Outside the transaction: sessions and logs are best-effort cleanup.
        try {
            $this->personalDataCleanup->deleteSessions($username, $email);
        } catch (\Throwable) {
            // Never fail the deletion because a session file could not be read.
        }

        try {
            $this->personalDataCleanup->scrubLogs(array_filter([$username, $email]));
        } catch (\Throwable) {
            // Never fail the deletion because a log file could not be rewritten.
        }
    }
}
