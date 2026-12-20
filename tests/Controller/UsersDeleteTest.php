<?php

namespace App\Tests\Controller;

use App\Entity\Answers;
use App\Entity\Attenders;
use App\Entity\Questionnaires;
use App\Entity\Questions;
use App\Entity\Steps;
use App\Entity\Suggestions;
use App\Entity\Users;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;

class UsersDeleteTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private Users $admin;
    private Users $target;
    private int $adminId;
    private int $targetId;
    /** @var object[] */
    private array $createdEntities = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
        $this->createdEntities = [];

        $this->admin = $this->createUser('delete-test-admin-'.bin2hex(random_bytes(4)), 'admin');
        $this->target = $this->createUser('delete-test-user-'.bin2hex(random_bytes(4)), 'user');
        $this->adminId = $this->admin->getId();
        $this->targetId = $this->target->getId();
    }

    protected function tearDown(): void
    {
        $this->entityManager->clear();

        foreach (array_reverse($this->createdEntities) as $entity) {
            $id = $entity->getId();
            if ($id === null) {
                continue;
            }
            $stored = $this->entityManager->find(\get_class($entity), $id);
            if ($stored !== null) {
                $this->entityManager->remove($stored);
            }
        }
        foreach ([isset($this->adminId) ? $this->adminId : null, isset($this->targetId) ? $this->targetId : null] as $id) {
            if ($id === null) {
                continue;
            }
            $stored = $this->entityManager->find(Users::class, $id);
            if ($stored !== null) {
                $this->entityManager->remove($stored);
            }
        }
        $this->entityManager->flush();

        parent::tearDown();
    }

    public function testAdminCanDeleteAnotherUser(): void
    {
        $targetId = $this->target->getId();
        $request = $this->createRequest($this->admin->getUsername(), 'POST', '/users/'.$targetId);
        $request->request->set('_token', $this->tokenFor($request, 'delete'.$targetId));

        $response = self::$kernel->handle($request);

        self::assertSame(302, $response->getStatusCode());
        self::assertStringEndsWith('/users/', (string) $response->headers->get('Location'));
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(Users::class, $targetId));
    }

    public function testAdminCannotDeleteOwnAccount(): void
    {
        $request = $this->createRequest($this->admin->getUsername(), 'POST', '/users/'.$this->adminId);
        $request->request->set('_token', $this->tokenFor($request, 'delete'.$this->adminId));

        $response = self::$kernel->handle($request);

        self::assertContains($response->getStatusCode(), [401, 403]);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Users::class, $this->adminId));
    }

    public function testDeletingUserCascadesToTheirQuestionnairesAndAnswers(): void
    {
        $related = $this->createQuestionnaireTree($this->target);
        $targetId = $this->target->getId();

        $request = $this->createRequest($this->admin->getUsername(), 'POST', '/users/'.$targetId);
        $request->request->set('_token', $this->tokenFor($request, 'delete'.$targetId));

        $response = self::$kernel->handle($request);

        self::assertSame(302, $response->getStatusCode());
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(Users::class, $targetId));
        foreach ($related as $entity) {
            if ($entity instanceof Attenders) {
                // The participant record is left without answers and is
                // therefore removed as well.
                self::assertNull($this->entityManager->find(Attenders::class, $entity->getId()));
                continue;
            }
            self::assertNull($this->entityManager->find(\get_class($entity), $entity->getId()));
        }
    }

    public function testUserCanDeleteOwnAccountWithPassword(): void
    {
        $userId = $this->target->getId();
        $request = $this->createRequest($this->target->getUsername(), 'POST', '/users/delete-account', [
            'password' => 'test-password',
        ]);
        $request->request->set('_token', $this->tokenFor($request, 'delete-account'));

        $response = self::$kernel->handle($request);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/', $response->headers->get('Location'));
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(Users::class, $userId));
    }

    public function testUserCannotDeleteOwnAccountWithWrongPassword(): void
    {
        $userId = $this->target->getId();
        $request = $this->createRequest($this->target->getUsername(), 'POST', '/users/delete-account', [
            'password' => 'wrong-password',
        ]);
        $request->request->set('_token', $this->tokenFor($request, 'delete-account'));

        $response = self::$kernel->handle($request);

        self::assertSame(200, $response->getStatusCode());
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Users::class, $userId));
    }

    public function testUserCannotDeleteOwnAccountWithInvalidCsrfToken(): void
    {
        $userId = $this->target->getId();
        $request = $this->createRequest($this->target->getUsername(), 'POST', '/users/delete-account', [
            'password' => 'test-password',
            '_token' => 'invalid-token',
        ]);

        $response = self::$kernel->handle($request);

        self::assertContains($response->getStatusCode(), [401, 403]);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Users::class, $userId));
    }

    public function testDeleteAccountPageRedirectsGuestsToLogin(): void
    {
        $request = Request::create('/users/delete-account');
        $request->setSession(new Session(new MockArraySessionStorage()));

        $response = self::$kernel->handle($request);

        self::assertSame(302, $response->getStatusCode());
        self::assertStringEndsWith('/users/login', (string) $response->headers->get('Location'));
    }

    public function testDeleteWithoutValidCsrfTokenKeepsUser(): void
    {
        $targetId = $this->target->getId();
        $request = $this->createRequest($this->admin->getUsername(), 'POST', '/users/'.$targetId, [
            '_token' => 'invalid-token',
        ]);

        $response = self::$kernel->handle($request);

        self::assertSame(302, $response->getStatusCode());
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Users::class, $targetId));
    }

    public function testNonAdminCannotDeleteAnotherUser(): void
    {
        $targetId = $this->target->getId();
        $request = $this->createRequest($this->target->getUsername(), 'POST', '/users/'.$targetId);
        $request->request->set('_token', $this->tokenFor($request, 'delete'.$targetId));

        $response = self::$kernel->handle($request);

        self::assertContains($response->getStatusCode(), [401, 403]);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Users::class, $targetId));
    }

    public function testDeleteButtonIsHiddenOnOwnPageAndShownOnOtherUserPage(): void
    {
        $ownPage = self::$kernel->handle(
            $this->createRequest($this->admin->getUsername(), 'GET', '/users/'.$this->adminId)
        );
        self::assertSame(200, $ownPage->getStatusCode());
        self::assertStringNotContainsString('btn-danger', (string) $ownPage->getContent());

        $otherPage = self::$kernel->handle(
            $this->createRequest($this->admin->getUsername(), 'GET', '/users/'.$this->targetId)
        );
        self::assertSame(200, $otherPage->getStatusCode());
        self::assertStringContainsString('btn-danger', (string) $otherPage->getContent());
    }

    public function testCreateAndEditFormsRenderWithHorizontalLayout(): void
    {
        $newPage = self::$kernel->handle(
            $this->createRequest($this->admin->getUsername(), 'GET', '/users/new')
        );
        self::assertSame(200, $newPage->getStatusCode());
        self::assertStringContainsString('form-horizontal', (string) $newPage->getContent());
        self::assertStringContainsString('col-sm-3 control-label', (string) $newPage->getContent());

        $editPage = self::$kernel->handle(
            $this->createRequest($this->admin->getUsername(), 'GET', '/users/'.$this->targetId.'/edit')
        );
        self::assertSame(200, $editPage->getStatusCode());
        self::assertStringContainsString('form-horizontal', (string) $editPage->getContent());
    }

    private function createUser(string $username, string $level): Users
    {
        $user = new Users();
        $user->setUsername($username);
        $user->setPassword(password_hash('test-password', PASSWORD_DEFAULT));
        $user->setEmail($username.'@example.test');
        $user->setActive(true);
        $user->setLevel($level);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    /**
     * @return object[] Entities in parent-to-child order
     */
    private function createQuestionnaireTree(Users $owner): array
    {
        $questionnaire = new Questionnaires();
        $questionnaire->setUser($owner);
        $questionnaire->setName('Cascade test questionnaire');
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
        $attender->setEmail('attender@example.test');
        $attender->setAttendDate(new \DateTimeImmutable());
        $this->entityManager->persist($attender);

        $answer = new Answers();
        $answer->setAttender($attender);
        $answer->setQuestion($question);
        $answer->setAnswer('Response');
        $this->entityManager->persist($answer);

        $this->entityManager->flush();

        return $this->createdEntities = [$questionnaire, $step, $question, $suggestion, $attender, $answer];
    }

    private function createRequest(string $username, string $method, string $uri, array $parameters = []): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('username', $username);

        $request = Request::create($uri, $method, $parameters);
        $request->setSession($session);

        return $request;
    }

    private function tokenFor(Request $request, string $tokenId): string
    {
        $requestStack = new RequestStack();
        $requestStack->push($request);
        $tokenManager = new CsrfTokenManager(new UriSafeTokenGenerator(), new SessionTokenStorage($requestStack));

        return $tokenManager->getToken($tokenId)->getValue();
    }
}
