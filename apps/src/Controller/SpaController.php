<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\FrontendAssets;
use App\Settings\SettingsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SpaController extends AbstractController
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly FrontendAssets $frontendAssets,
    ) {
    }

    #[Route('/', name: 'spa_dashboard', methods: ['GET'])]
    public function dashboard(): Response
    {
        return $this->renderPage();
    }

    #[Route('/reglages', name: 'spa_settings', methods: ['GET'])]
    public function reglages(): Response
    {
        return $this->renderPage();
    }

    #[Route('/{path}', name: 'spa_fallback', requirements: ['path' => '(?!api(?:/|$)).+'], methods: ['GET'])]
    public function fallback(string $path): Response
    {
        return $this->renderPage();
    }

    private function renderPage(): Response
    {
        return $this->render('base.html.twig', [
            'theme' => $this->settings->getConfig()['theme'],
            'assets' => $this->frontendAssets->getEntryAssets(),
        ]);
    }
}
