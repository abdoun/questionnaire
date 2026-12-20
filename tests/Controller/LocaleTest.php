<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class LocaleTest extends KernelTestCase
{
    private function createRequest(string $uri, string $locale = 'en'): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('_locale', $locale);

        $request = Request::create($uri);
        $request->setSession($session);

        return $request;
    }

    public function testAboutPageIsTranslatedIntoGerman(): void
    {
        self::bootKernel();
        $response = self::$kernel->handle($this->createRequest('/about', 'de'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Über Questionnaire', (string) $response->getContent());
    }

    public function testArabicPageIsRenderedRightToLeft(): void
    {
        self::bootKernel();
        $response = self::$kernel->handle($this->createRequest('/about', 'ar'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('dir="rtl"', (string) $response->getContent());
    }

    public function testLocaleSwitchStoresLocaleInSession(): void
    {
        self::bootKernel();
        $request = $this->createRequest('/locale/de?target=/about');
        $response = self::$kernel->handle($request);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/about', $response->headers->get('Location'));
        self::assertSame('de', $request->getSession()->get('_locale'));
    }

    public function testLocaleSwitchDoesNotRedirectToAnotherHost(): void
    {
        self::bootKernel();
        $response = self::$kernel->handle($this->createRequest('/locale/de?target=//evil.example'));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/', $response->headers->get('Location'));
    }

    public function testUnsupportedLocaleIsRejected(): void
    {
        self::bootKernel();
        $response = self::$kernel->handle($this->createRequest('/locale/xx'));

        self::assertSame(404, $response->getStatusCode());
    }
}
