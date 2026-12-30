<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\SyncDueCommand;
use App\Persistence\SchemaFactory;
use App\Security\SecretBox;
use App\Settings\SettingsService;
use App\Widget\SyncWidgetHandler;
use App\Widget\WidgetCacheStore;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\MessageBusInterface;

final class SyncDueCommandTest extends TestCase
{
    public function testSyncModeInvokesHandlerDirectlyAndNotBus(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        SchemaFactory::createTables($connection);
        $settings = new SettingsService($connection, new SecretBox('test-secret-32-bytes-xxxxxxxxxxxx'));
        $cache = new WidgetCacheStore($connection);
        $bus = $this->createMock(MessageBusInterface::class);
        $handler = $this->createMock(SyncWidgetHandler::class);

        $bus->expects($this->never())->method('dispatch');
        $handler->expects($this->exactly(21))->method('__invoke');

        $command = new SyncDueCommand($settings, $cache, $bus, $handler);
        $tester = new CommandTester($command);
        $exit = $tester->execute(['--missing-only' => true, '--sync' => true]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('21 synchronisation(s)', $tester->getDisplay());
    }

    public function testDispatchModeUsesBusWhenSyncNotRequested(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        SchemaFactory::createTables($connection);
        $settings = new SettingsService($connection, new SecretBox('test-secret-32-bytes-xxxxxxxxxxxx'));
        $cache = new WidgetCacheStore($connection);
        $dispatchCount = 0;
        $bus = new class ($dispatchCount) implements MessageBusInterface {
            public int $calls = 0;
            public function dispatch(object $message, array $stamps = []): \Symfony\Component\Messenger\Envelope
            {
                ++$this->calls;
                return new \Symfony\Component\Messenger\Envelope($message);
            }
        };
        $handler = $this->createMock(SyncWidgetHandler::class);

        $handler->expects($this->never())->method('__invoke');

        $command = new SyncDueCommand($settings, $cache, $bus, $handler);
        $tester = new CommandTester($command);
        $exit = $tester->execute(['--missing-only' => true]);

        $this->assertSame(0, $exit);
        $this->assertSame(21, $bus->calls);
    }
}
