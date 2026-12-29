<?php

declare(strict_types=1);

namespace App\Widget;

use App\Service\ErrorSanitizer;
use App\Settings\SettingsService;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SyncWidgetHandler
{
    public function __construct(
        private readonly WidgetRegistry $registry,
        private readonly WidgetCacheStore $cacheStore,
        private readonly SettingsService $settings,
        private readonly LockFactory $lockFactory,
        private readonly WidgetPublisher $publisher,
        private readonly ErrorSanitizer $errorSanitizer,
    ) {
    }

    public function __invoke(SyncWidgetMessage $message): void
    {
        $id = $message->widgetId;
        if (!$this->registry->has($id)) {
            return;
        }

        $lock = $this->lockFactory->createLock('widget_sync_' . $id, 300.0);
        if (!$lock->acquire()) {
            return;
        }

        try {
            $interval = (int) ($this->settings->getConfig()['widgets'][$id]['intervalSeconds'] ?? 300);
            $nextSync = (new \DateTimeImmutable())->modify("+{$interval} seconds")->format(DATE_ATOM);

            try {
                $data = $this->registry->connector($id)->fetch();
                $partial = $data['_partialError'] ?? null;
                unset($data['_partialError']);
                $status = is_string($partial) && $partial !== '' ? 'partial' : 'ok';
                $this->cacheStore->saveResult($id, $data, $status, $status === 'partial' ? $this->errorSanitizer->sanitize($partial) : null, $nextSync);
            } catch (\Throwable $e) {
                $this->cacheStore->markError($id, $this->errorSanitizer->sanitize($e->getMessage()), $nextSync);
            }

            $this->publisher->publishUpdated($id);
        } finally {
            $lock->release();
        }
    }
}
