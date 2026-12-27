<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UsersRepository;
use App\Service\UserDeletionService;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes accounts that have not logged in for a configurable number of days,
 * together with all related data (via UserDeletionService). Intended to be run
 * daily from cron.
 */
#[AsCommand(
    name: 'app:users:delete-inactive',
    description: 'Delete user accounts inactive for 90 days (or a custom period)',
)]
final class DeleteInactiveUsersCommand extends Command
{
    public function __construct(
        private UsersRepository $usersRepository,
        private UserDeletionService $userDeletion,
        private ManagerRegistry $doctrine,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Minimum number of days without a login', '90')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show which accounts would be deleted without deleting them');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = filter_var($input->getOption('days'), FILTER_VALIDATE_INT);
        if ($days === false || $days < 1) {
            $output->writeln('<error>The --days option must be a positive integer.</error>');

            return Command::INVALID;
        }

        $cutoff = new \DateTimeImmutable('-'.$days.' days');
        $dryRun = (bool) $input->getOption('dry-run');
        $users = $this->usersRepository->findInactiveSince($cutoff);
        $count = 0;

        foreach ($users as $user) {
            $activity = $user->getLastLoginAt() ?? $user->getCreatedAt();
            $output->writeln(sprintf(
                '%s user #%d "%s" (last activity: %s)',
                $dryRun ? 'Would delete' : 'Deleting',
                $user->getId(),
                $user->getUsername(),
                $activity !== null ? $activity->format('Y-m-d H:i:s') : 'unknown',
            ));

            if (!$dryRun) {
                $this->userDeletion->delete($user);
                // DQL deletes in UserDeletionService bypass the identity map.
                $this->doctrine->getManager()->clear();
            }
            $count++;
        }

        $output->writeln(sprintf(
            $dryRun ? '%d account(s) would be deleted (dry run).' : 'Deleted %d inactive account(s).',
            $count,
        ));

        return Command::SUCCESS;
    }
}
