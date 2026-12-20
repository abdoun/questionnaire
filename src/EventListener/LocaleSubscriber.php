<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class LocaleSubscriber implements EventSubscriberInterface
{
    public const SUPPORTED_LOCALES = ['en', 'de', 'tr', 'ar'];
    public const COOKIE_NAME = 'questionnaire_locale';

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $locale = null;

        if ($request->hasSession()) {
            $locale = $request->getSession()->get('_locale');
        }

        if (!is_string($locale) || $locale === '') {
            $locale = $request->cookies->get(self::COOKIE_NAME);
        }

        if (is_string($locale) && in_array($locale, self::SUPPORTED_LOCALES, true)) {
            $request->setLocale($locale);
        }
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [['onKernelRequest', 20]],
        ];
    }
}
