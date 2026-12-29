<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 20)]
final class CsrfHeaderListener
{
    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if (!in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }
        $path = $request->getPathInfo();
        if (!str_starts_with($path, '/api') && !str_starts_with($path, '/auth')) {
            return;
        }
        if ($request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            $event->setResponse(new JsonResponse(['error' => 'Requête cross-site refusée'], 403));
        }
    }
}
