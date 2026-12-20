<?php

namespace App\Controller;

use App\EventListener\LocaleSubscriber;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LocaleController extends AbstractController
{
    #[Route('/locale/{locale}', name: 'locale_switch', requirements: ['locale' => 'en|de|tr|ar'], methods: ['GET'])]
    public function switchLocale(Request $request, string $locale): Response
    {
        if (!in_array($locale, LocaleSubscriber::SUPPORTED_LOCALES, true)) {
            throw $this->createNotFoundException();
        }

        $request->getSession()->set('_locale', $locale);

        $target = $request->query->get('target');
        if (
            !is_string($target)
            || $target === ''
            || !str_starts_with($target, '/')
            || str_starts_with($target, '//')
            || str_contains($target, '\\')
            || preg_match('/[\r\n]/', $target) === 1
        ) {
            $target = $this->generateUrl('homepage');
        }

        return $this->redirect($target);
    }
}
