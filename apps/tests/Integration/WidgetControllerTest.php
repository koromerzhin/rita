<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Persistence\SchemaFactory;
use App\Widget\SyncWidgetMessage;
use App\Widget\WidgetCacheStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class WidgetControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => 'test']);
        $this->client->disableReboot();
        $dbPath = dirname(__DIR__, 2) . '/var/test_rita.db';
        if (file_exists($dbPath)) {
            unlink($dbPath);
        }
        $conn = static::getContainer()->get('doctrine.dbal.default_connection');
        SchemaFactory::createTables($conn);
    }

    public function testDashboardWidgetsSyncEtInconnu(): void
    {
        $this->client->request('GET', '/api/widgets/inconnu');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/api/dashboard');
        self::assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('dark', $data['theme']);
        self::assertCount(19, $data['widgets']);
        self::assertSame('gmail', $data['widgets'][0]['id']);
        self::assertSame('never_synced', $data['widgets'][0]['status']);
        self::assertNull($data['widgets'][0]['data']);

        $store = new WidgetCacheStore(static::getContainer()->get('doctrine.dbal.default_connection'));
        $store->saveResult('weather', ['temperature' => 12.5], 'ok', null, (new \DateTimeImmutable('+15 minutes'))->format(\DateTimeInterface::ATOM));

        $this->client->request('GET', '/api/widgets/weather');
        self::assertResponseIsSuccessful();
        $w = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('ok', $w['status']);
        self::assertSame(12.5, $w['data']['temperature']);

        $this->client->request('PUT', '/api/settings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['widgets' => ['gmail' => ['enabled' => false]]]));
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/dashboard');
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertCount(18, $data['widgets']);

        $this->client->request('POST', '/api/widgets/gmail/sync');
        self::assertResponseStatusCodeSame(400);

        $this->client->request('POST', '/api/widgets/weather/sync');
        self::assertResponseStatusCodeSame(202);
        self::assertSame(['dispatched' => true], json_decode($this->client->getResponse()->getContent(), true));

        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        self::assertCount(1, $transport->getSent());
        $msg = $transport->getSent()[0]->getMessage();
        self::assertInstanceOf(SyncWidgetMessage::class, $msg);
        self::assertSame('weather', $msg->widgetId);

        $this->client->request('POST', '/api/widgets/sync-all');
        self::assertResponseStatusCodeSame(202);
        self::assertSame(['dispatched' => 18], json_decode($this->client->getResponse()->getContent(), true));
    }
}
