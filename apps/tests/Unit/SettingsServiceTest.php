<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Persistence\SchemaFactory;
use App\Security\SecretBox;
use App\Settings\SettingsService;
use App\Widget\WidgetMetadata;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SettingsServiceTest extends TestCase
{
    private Connection $conn;
    private SettingsService $service;

    protected function setUp(): void
    {
        $this->conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        SchemaFactory::createTables($this->conn);
        $this->service = new SettingsService($this->conn, new SecretBox('test-app-secret'));
    }

    public function testDefautsInitiaux(): void
    {
        $cfg = $this->service->getConfig();
        self::assertSame('dark', $cfg['theme']);
        self::assertFalse($cfg['ciIncludeForks']);
        self::assertTrue($cfg['excludeArchived']);
        self::assertSame(['mode' => 'all', 'repos' => []], $cfg['issuesRepoFilter']);
        self::assertSame(['mode' => 'all', 'repos' => []], $cfg['ciRepoFilter']);
        self::assertSame([], $cfg['trackedPackages']);
        self::assertNull($cfg['googleEmail']);
        self::assertSame('Paris', $cfg['weatherCity']['name']);
        self::assertSame(48.8566, $cfg['weatherCity']['latitude']);

        self::assertSame(WidgetMetadata::ORDER, array_keys($cfg['widgets']));
        foreach (WidgetMetadata::ORDER as $i => $id) {
            self::assertSame([
                'enabled' => true,
                'order' => $i + 1,
                'intervalSeconds' => WidgetMetadata::DEFAULT_INTERVALS[$id],
            ], $cfg['widgets'][$id]);
        }
        self::assertSame([120, 300, 120, 300, 300, 300, 300, 300, 3600, 3600, 3600, 3600, 300, 900, 120, 3600, 3600, 120, 3600, 3600, 300, 3600, 3600], array_values(WidgetMetadata::DEFAULT_INTERVALS));
        self::assertCount(23, WidgetMetadata::TITLES);
    }

    public function testSecretsJamaisExposesEtKeep(): void
    {
        $this->service->setSecrets(['github_token' => 'ghp-secret-123']);
        self::assertSame('ghp-secret-123', $this->service->getSecret('github_token'));

        $raw = (string) $this->conn->fetchOne("SELECT value FROM settings WHERE setting_key = 'secret.github_token'");
        self::assertStringNotContainsString('ghp-secret-123', $raw);
        self::assertNotSame('', $raw);

        $this->service->update(['secrets' => ['github_token' => '__KEEP__', 'librariesio_api_key' => '']]);
        self::assertSame('ghp-secret-123', $this->service->getSecret('github_token'));
        self::assertNull($this->service->getSecret('librariesio_api_key'));

        // Clé plate acceptée aussi
        $this->service->update(['librariesio_api_key' => 'lib-key-42']);
        self::assertSame('lib-key-42', $this->service->getSecret('librariesio_api_key'));

        $json = (string) json_encode($this->service->getPublic());
        self::assertStringNotContainsString('ghp-secret-123', $json);
        self::assertStringNotContainsString('secret-123', $json);
        self::assertStringNotContainsString('lib-key-42', $json);
        self::assertStringContainsString('"github_token":{"configured":true}', $json);
        self::assertStringContainsString('"librariesio_api_key":{"configured":true}', $json);
        self::assertStringContainsString('"jellyfin_api_key":{"configured":false}', $json);

        $this->service->clearSecrets(['github_token', 'unknown_secret']);
        self::assertNull($this->service->getSecret('github_token'));
    }

    public function testValidationIntervallesEtFiltres(): void
    {
        foreach ([30, 0, -5, 90000] as $bad) {
            try {
                $this->service->update(['widgets' => ['gmail' => ['intervalSeconds' => $bad]]]);
                self::fail("Intervalle $bad aurait dû être refusé");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }

        $this->service->update(['issuesRepoFilter' => ['mode' => 'selected', 'repos' => ['koromerzhin/rita']]]);
        $pub = $this->service->getPublic();
        self::assertSame(['mode' => 'selected', 'repos' => ['koromerzhin/rita']], $pub['issuesRepoFilter']);
        self::assertSame(['mode' => 'all', 'repos' => []], $pub['ciRepoFilter']);

        $this->service->update(['theme' => 'light', 'widgets' => ['weather' => ['intervalSeconds' => 600, 'enabled' => false]]]);
        $fresh = new SettingsService($this->conn, new SecretBox('test-app-secret'));
        self::assertSame('light', $fresh->getConfig()['theme']);
        self::assertSame(600, $fresh->getConfig()['widgets']['weather']['intervalSeconds']);
        self::assertFalse($fresh->getConfig()['widgets']['weather']['enabled']);
    }

    public function testValidationAutresChamps(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->update(['theme' => 'bleu']);
    }

    public function testTrackedPackagesValidationEtDedoublonnage(): void
    {
        $tooMany = array_map(static fn (int $i): array => ['platform' => 'npm', 'name' => "p$i"], range(1, 101));
        try {
            $this->service->update(['trackedPackages' => $tooMany]);
            self::fail('101 packages auraient dû être refusés');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->service->update(['trackedPackages' => [
            ['platform' => 'npm', 'name' => 'vue'],
            ['platform' => 'npm', 'name' => 'vue'],
            ['platform' => 'packagist', 'name' => 'symfony/console'],
        ]]);
        self::assertSame([
            ['platform' => 'npm', 'name' => 'vue'],
            ['platform' => 'packagist', 'name' => 'symfony/console'],
        ], $this->service->getConfig()['trackedPackages']);
    }
}
