<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\DeleteInactiveUsersCommand;
use App\Entity\Answers;
use App\Entity\Attenders;
use App\Entity\Questionnaires;
use App\Entity\Questions;
use App\Entity\Steps;
use App\Entity\Suggestions;
use App\Entity\Users;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class DeleteInactiveUsersCommandTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private Connection $connection;
    private DeleteInactiveUsersCommand $command;
    /** @var int[] */
    private array $createdUserIds = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
        $this->connection = $this->entityManager->getConnection();
        $this->command = self::getContainer()->get(DeleteInactiveUsersCommand::class);
        $this->createdUserIds = [];
    }

    protected function tearDown(): void
    {
        $this->entityManager->clear();
        foreach (array_reverse($this->createdUserIds) as $id) {
            $user = $this->entityManager->find(Users::class, $id);
            if ($user !== null) {
                $this->entityManager->remove($user);
            }
        }
        $this->entityManager->flush();

        parent::tearDown();
    }

    public function testDeletesInactiveUserAndRelatedData(): void
    {
        $user = $this->createUser('user', '-91 days');
        $userId = $user->getId();
        $related = array_map(
            static fn (object $entity): array => [\get_class($entity), $entity->getId()],
            $this->createQuestionnaireTree($user),
        );

        $tester = $this->runCommand();
        $this->entityManager->clear();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Deleted 1 inactive account(s).', $tester->getDisplay());
        self::assertNull($this->entityManager->find(Users::class, $userId));
        foreach ($related as [$class, $id]) {
            self::assertNull($this->entityManager->find($class, $id));
        }
    }

    public function testKeepsRecentlyLoggedInUser(): void
    {
        $user = $this->createUser('user', '-10 days');
        $this->setActivity($user, '-10 days', '-10 days');

        $tester = $this->runCommand();
        $this->entityManager->clear();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Deleted 0 inactive account(s).', $tester->getDisplay());
        self::assertNotNull($this->entityManager->find(Users::class, $user->getId()));
    }

    public function testKeepsAdminAndAccountsWithoutKnownActivity(): void
    {
        $admin = $this->createUser('admin', '-365 days');
        $legacy = $this->createUser('user', null);

        $tester = $this->runCommand();
        $this->entityManager->clear();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Deleted 0 inactive account(s).', $tester->getDisplay());
        self::assertNotNull($this->entityManager->find(Users::class, $admin->getId()));
        self::assertNotNull($this->entityManager->find(Users::class, $legacy->getId()));
    }

    public function testNeverLoggedInUserIsDeletedAfterCreationThreshold(): void
    {
        $user = $this->createUser('user', null);
        $userId = $user->getId();
        $this->setActivity($user, '-91 days', null);

        $tester = $this->runCommand();
        $this->entityManager->clear();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Deleted 1 inactive account(s).', $tester->getDisplay());
        self::assertNull($this->entityManager->find(Users::class, $userId));
    }

    public function testDryRunDoesNotDelete(): void
    {
        $user = $this->createUser('user', '-100 days');

        $tester = $this->runCommand(['--dry-run' => true]);
        $this->entityManager->clear();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Would delete user #'.$user->getId(), $tester->getDisplay());
        self::assertStringContainsString('1 account(s) would be deleted (dry run).', $tester->getDisplay());
        self::assertNotNull($this->entityManager->find(Users::class, $user->getId()));
    }

    public function testDaysOptionChangesCutoff(): void
    {
        $user = $this->createUser('user', '-60 days');
        $userId = $user->getId();

        self::assertStringContainsString('Deleted 0 inactive account(s).', $this->runCommand()->getDisplay());
        $tester = $this->runCommand(['--days' => '30']);
        $this->entityManager->clear();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Deleted 1 inactive account(s).', $tester->getDisplay());
        self::assertNull($this->entityManager->find(Users::class, $userId));
    }

    public function testInvalidDaysOption(): void
    {
        $tester = $this->runCommand(['--days' => '0']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('positive integer', $tester->getDisplay());
    }

    public function testSigninRecordsLastLoginAt(): void
    {
        $user = $this->createUser('user', null);
        $this->setActivity($user, '-100 days', '-100 days');

        $session = new Session(new MockArraySessionStorage());
        $session->set('new_string', 'ABCD');
        $request = Request::create('/users/signin', 'POST', [
            'username' => $user->getUsername(),
            'password' => 'test-password',
            'code_capthca' => 'ABCD',
        ]);
        $request->setSession($session);
        self::$kernel->handle($request);

        $this->entityManager->clear();
        $updated = $this->entityManager->find(Users::class, $user->getId());
        self::assertNotNull($updated->getLastLoginAt());
        self::assertGreaterThan(new \DateTimeImmutable('-1 minute'), $updated->getLastLoginAt());

        $tester = $this->runCommand();
        self::assertStringContainsString('Deleted 0 inactive account(s).', $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function runCommand(array $options = []): CommandTester
    {
        $tester = new CommandTester($this->command);
        $tester->execute($options, ['capture_stderr_separately' => true]);

        return $tester;
    }

    private function createUser(string $level, ?string $lastActivity): Users
    {
        $suffix = bin2hex(random_bytes(4));
        $user = new Users();
        $user->setUsername('janitor-'.$level.'-'.$suffix);
        $user->setPassword(password_hash('test-password', PASSWORD_DEFAULT));
        $user->setEmail($user->getUsername().'@example.test');
        $user->setActive(true);
        $user->setLevel($level);

        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->createdUserIds[] = $user->getId();

        if ($lastActivity !== null) {
            $this->setActivity($user, $lastActivity, $lastActivity);
            $this->entityManager->refresh($user);
        }

        return $user;
    }

    private function setActivity(Users $user, ?string $createdAt, ?string $lastLoginAt): void
    {
        $this->connection->executeStatement(
            'UPDATE users SET created_at = :created_at, last_login_at = :last_login_at WHERE id = :id',
            [
                'created_at' => $createdAt !== null ? (new \DateTimeImmutable($createdAt))->format('Y-m-d H:i:s') : null,
                'last_login_at' => $lastLoginAt !== null ? (new \DateTimeImmutable($lastLoginAt))->format('Y-m-d H:i:s') : null,
                'id' => $user->getId(),
            ],
        );
    }

    /**
     * @return object[] Entities in parent-to-child order
     */
    private function createQuestionnaireTree(Users $owner): array
    {
        $questionnaire = new Questionnaires();
        $questionnaire->setUser($owner);
        $questionnaire->setName('Janitor test questionnaire');
        $questionnaire->setPublishDate(new \DateTimeImmutable());
        $questionnaire->setActive(true);
        $this->entityManager->persist($questionnaire);

        $step = new Steps();
        $step->setQuestionnaire($questionnaire);
        $step->setName('Step');
        $step->setActive(true);
        $this->entityManager->persist($step);

        $question = new Questions();
        $question->setStep($step);
        $question->setQuestionText('Question');
        $question->setActive(true);
        $question->setQuestionType('text');
        $this->entityManager->persist($question);

        $suggestion = new Suggestions();
        $suggestion->setQuestion($question);
        $suggestion->setAnswer('Suggested answer');
        $suggestion->setActive(true);
        $this->entityManager->persist($suggestion);

        $attender = new Attenders();
        $attender->setNname('Test attender');
        $attender->setEmail($owner->getEmail());
        $attender->setAttendDate(new \DateTimeImmutable());
        $this->entityManager->persist($attender);

        $answer = new Answers();
        $answer->setAttender($attender);
        $answer->setQuestion($question);
        $answer->setAnswer('Response');
        $this->entityManager->persist($answer);

        $this->entityManager->flush();

        return [$questionnaire, $step, $question, $suggestion, $attender, $answer];
    }
}
