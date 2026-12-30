<?php

declare(strict_types=1);

namespace App\Tests\Unit\Widget;

use App\Persistence\SchemaFactory;
use App\Security\SecretBox;
use App\Service\ErrorSanitizer;
use App\Settings\SettingsService;
use App\Widget\SyncWidgetHandler;
use App\Widget\SyncWidgetMessage;
use App\Widget\WidgetCacheStore;
use App\Widget\WidgetConnectorInterface;
use App\Widget\WidgetPublisher;
use App\Widget\WidgetRegistry;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

final class SyncWidgetHandlerTest extends TestCase
{
    private WidgetCacheStore $store;
    private SettingsService $settings;
    private LockFactory $lockFactory;

    protected function setUp(): void
    {
        $conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        SchemaFactory::createTables($conn);
        $this->store = new WidgetCacheStore($conn);
        $this->settings = new SettingsService($conn, new SecretBox('test-secret'));
        $this->lockFactory = new LockFactory(new InMemoryStore());
    }

    private function makeHandler(WidgetConnectorInterface $connector, HubInterface $hub): SyncWidgetHandler
    {
        $registry = new WidgetRegistry([$connector]);

        return new SyncWidgetHandler(
            $registry,
            $this->store,
            $this->settings,
            $this->lockFactory,
            new WidgetPublisher($hub, new NullLogger()),
            new ErrorSanitizer(),
        );
    }

    public function testSuccesSauvegardeEtPublie(): void
    {
        $connector = new class implements WidgetConnectorInterface {
            public static function widgetId(): string
            {
                return 'weather';
            }

            public function fetch(): array
            {
                return ['temperature' => 12.5];
            }
        };

        $hub = $this->createMock(HubInterface::class);
        $hub->expects($this->once())->method('publish')->with($this->callback(function (Update $u): bool {
            $data = json_decode($u->getData(), true);

            return $u->isPrivate() === false
                && $u->getTopics() === [WidgetPublisher::TOPIC]
                && $data['type'] === 'widget.updated'
                && $data['widget'] === 'weather'
                && is_string($data['syncedAt'] ?? null) && $data['syncedAt'] !== '';
        }))->willReturn('urn:uuid:test');

        ($this->makeHandler($connector, $hub))(new SyncWidgetMessage('weather'));

        $row = $this->store->find('weather');
        self::assertNotNull($row);
        self::assertSame('ok', $row['status']);
        self::assertSame(['temperature' => 12.5], $row['payload']);
        self::assertNull($row['errorMessage']);
        self::assertNotNull($row['lastSyncAt']);
        self::assertNotNull($row['nextSyncAt']);
    }

    public function testErreurConserveLeCacheEtSanitizeLeMessage(): void
    {
        $this->store->saveResult('weather', ['temperature' => 20.0], 'ok', null, '2026-12-29T18:00:00+01:00');
        $before = $this->store->find('weather');
        self::assertNotNull($before);

        $connector = new class implements WidgetConnectorInterface {
            public static function widgetId(): string
            {
                return 'weather';
            }

            public function fetch(): array
            {
                throw new \RuntimeException('HTTP 401 GET https://libraries.io/api/npm/vue?api_key=supersecret api_key=supersecret');
            }
        };

        $hub = $this->createMock(HubInterface::class);
        $hub->expects($this->once())->method('publish')->willReturn('urn:uuid:test');

        ($this->makeHandler($connector, $hub))(new SyncWidgetMessage('weather'));

        $after = $this->store->find('weather');
        self::assertNotNull($after);
        self::assertSame('error', $after['status']);
        self::assertSame(['temperature' => 20.0], $after['payload']);
        self::assertSame($before['lastSyncAt'], $after['lastSyncAt']);
        self::assertIsString($after['errorMessage']);
        self::assertStringNotContainsString('supersecret', $after['errorMessage']);
        self::assertStringNotContainsString('api_key', $after['errorMessage']);
        self::assertNotNull($after['nextSyncAt']);
    }

    public function testResultatPartielRetireLaCleReservee(): void
    {
        $connector = new class implements WidgetConnectorInterface {
            public static function widgetId(): string
            {
                return 'weather';
            }

            public function fetch(): array
            {
                return ['a' => 1, '_partialError' => 'Quota atteint https://x.test?api_key=zzz'];
            }
        };

        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturn('urn:uuid:test');

        ($this->makeHandler($connector, $hub))(new SyncWidgetMessage('weather'));

        $row = $this->store->find('weather');
        self::assertNotNull($row);
        self::assertSame(['a' => 1], $row['payload']);
        self::assertSame('partial', $row['status']);
        self::assertNotNull($row['errorMessage']);
        self::assertStringNotContainsString('zzz', $row['errorMessage']);
    }

    public function testVerrouDejaPrisIgnoreSansFetch(): void
    {
        $connector = new class implements WidgetConnectorInterface {
            public int $calls = 0;

            public static function widgetId(): string
            {
                return 'weather';
            }

            public function fetch(): array
            {
                ++$this->calls;

                return ['ok' => true];
            }
        };

        $pre = $this->lockFactory->createLock('widget_sync_weather', 300.0);
        self::assertTrue($pre->acquire());

        $hub = $this->createMock(HubInterface::class);
        $hub->expects($this->never())->method('publish');

        try {
            ($this->makeHandler($connector, $hub))(new SyncWidgetMessage('weather'));
            self::assertSame(0, $connector->calls);
            self::assertNull($this->store->find('weather'));
        } finally {
            $pre->release();
        }
    }

    public function testMessageInconnuEstIgnore(): void
    {
        $connector = new class implements WidgetConnectorInterface {
            public static function widgetId(): string
            {
                return 'weather';
            }

            public function fetch(): array
            {
                return [];
            }
        };
        $hub = $this->createMock(HubInterface::class);
        $hub->expects($this->never())->method('publish');

        ($this->makeHandler($connector, $hub))(new SyncWidgetMessage('inconnu'));
    }
}
