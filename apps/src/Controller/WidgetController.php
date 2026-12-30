<?php

declare(strict_types=1);

namespace App\Controller;

use App\Settings\SettingsService;
use App\Widget\SyncWidgetMessage;
use App\Widget\WidgetCacheStore;
use App\Widget\WidgetMetadata;
use App\Widget\WidgetRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final class WidgetController extends AbstractController
{
    public function __construct(
        private readonly WidgetRegistry $registry,
        private readonly WidgetCacheStore $cacheStore,
        private readonly SettingsService $settings,
        private readonly MessageBusInterface $bus,
    ) {
    }

    #[Route('/api/dashboard', name: 'api_dashboard', methods: ['GET'])]
    public function dashboard(): JsonResponse
    {
        $config = $this->settings->getConfig();
        $active = array_filter(
            WidgetMetadata::ORDER,
            static fn (string $id): bool => $config['widgets'][$id]['enabled']
        );
        usort($active, fn (string $a, string $b): int => $config['widgets'][$a]['order'] <=> $config['widgets'][$b]['order'] ?: strcmp($a, $b));

        return $this->json([
            'theme' => $config['theme'],
            'settings' => ['jellyfinCounts' => $config['jellyfinCounts'] ?? ['movies' => true, 'series' => true, 'episodes' => true, 'songs' => false, 'collections' => true]],
            'dashboard' => $config['dashboard'] ?? null,
            'widgets' => array_values(array_map(fn (string $id): array => $this->buildItem($id), $active)),
        ]);
    }

    #[Route('/api/widgets/sync-all', name: 'api_widgets_sync_all', methods: ['POST'])]
    public function syncAll(): JsonResponse
    {
        $config = $this->settings->getConfig();
        $count = 0;
        foreach (WidgetMetadata::ORDER as $id) {
            if ($config['widgets'][$id]['enabled']) {
                $this->bus->dispatch(new SyncWidgetMessage($id));
                ++$count;
            }
        }
        return $this->json(['dispatched' => $count], 202);
    }

    #[Route('/api/widgets/{id}', name: 'api_widget_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        if (!WidgetMetadata::isValidId($id)) {
            return $this->json(['error' => 'Widget inconnu'], 404);
        }
        return $this->json($this->buildItem($id));
    }

    #[Route('/api/widgets/{id}/sync', name: 'api_widget_sync', methods: ['POST'])]
    public function sync(string $id): JsonResponse
    {
        if (!WidgetMetadata::isValidId($id)) {
            return $this->json(['error' => 'Widget inconnu'], 404);
        }
        if (!$this->settings->getConfig()['widgets'][$id]['enabled']) {
            return $this->json(['error' => 'Widget désactivé dans les réglages'], 400);
        }
        $this->bus->dispatch(new SyncWidgetMessage($id));
        return $this->json(['dispatched' => true], 202);
    }

    private function buildItem(string $id): array
    {
        $cfg = $this->settings->getConfig()['widgets'][$id];
        $row = $this->cacheStore->find($id);
        return [
            'id' => $id,
            'title' => WidgetMetadata::TITLES[$id] ?? $id,
            'enabled' => $cfg['enabled'],
            'order' => $cfg['order'],
            'intervalSeconds' => $cfg['intervalSeconds'],
            'status' => $row['status'] ?? 'never_synced',
            'lastSyncAt' => $row['lastSyncAt'] ?? null,
            'nextSyncAt' => $row['nextSyncAt'] ?? null,
            'errorMessage' => $row['errorMessage'] ?? null,
            'data' => $row['payload'] ?? null,
        ];
    }
}