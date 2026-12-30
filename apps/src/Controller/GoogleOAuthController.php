<?php

declare(strict_types=1);

namespace App\Controller;

use App\Google\GoogleAuthException;
use App\Google\GoogleTokenProvider;
use App\Service\ErrorSanitizer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class GoogleOAuthController extends AbstractController
{
    public function __construct(
        private readonly GoogleTokenProvider $google,
        private readonly ErrorSanitizer $sanitizer,
    ) {
    }

    #[Route('/auth/google/connect', name: 'auth_google_connect', methods: ['GET'])]
    public function connect(Request $request): RedirectResponse
    {
        if (!$this->google->isClientConfigured()) {
            return new RedirectResponse('/reglages?google=missing_client');
        }
        $state = bin2hex(random_bytes(16));
        $request->getSession()->set('google_oauth_state', $state);
        return new RedirectResponse($this->google->buildAuthUrl($state));
    }

    #[Route('/auth/google/callback', name: 'auth_google_callback', methods: ['GET'])]
    public function callback(Request $request): RedirectResponse
    {
        $session = $request->getSession();
        $expected = (string) $session->get('google_oauth_state', '');
        $session->remove('google_oauth_state');
        $state = (string) $request->query->get('state', '');
        $error = $request->query->get('error');
        $code = $request->query->get('code');

        if ($error !== null || $expected === '' || !hash_equals($expected, $state) || !is_string($code) || $code === '') {
            $reason = is_string($error) && $error !== '' ? $error : 'state ou code invalide';
            return new RedirectResponse('/reglages?google=error&message=' . rawurlencode($this->sanitizer->sanitize($reason)));
        }

        try {
            $this->google->exchangeCode($code);
            return new RedirectResponse('/reglages?google=connected');
        } catch (GoogleAuthException $e) {
            return new RedirectResponse('/reglages?google=error&message=' . rawurlencode($this->sanitizer->sanitize($e->getMessage())));
        }
    }

    #[Route('/auth/google/disconnect', name: 'auth_google_disconnect', methods: ['POST'])]
    public function disconnect(Request $request): JsonResponse
    {
        $email = $request->request->get('email');
        if (is_string($email) && $email !== '') {
            $this->google->revokeAccount($email);
        } else {
            $this->google->revoke();
        }
        return $this->json(['ok' => true]);
    }
}
