<?php

declare(strict_types=1);

namespace App\Tests\Unit\Widget;

use App\Widget\WidgetConnectorInterface;
use App\Widget\WidgetMetadata;
use App\Widget\WidgetRegistry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class WidgetRegistryTest extends TestCase
{
    public function testRegistreConnaitLesHuitWidgetsEtRetourneLeConnecteur(): void
    {
        $fakeWeather = new class implements WidgetConnectorInterface {
            public static function widgetId(): string
            {
                return 'weather';
            }

            public function fetch(): array
            {
                return ['ok' => true];
            }
        };

        $fakeGmail = new class implements WidgetConnectorInterface {
            public static function widgetId(): string
            {
                return 'gmail';
            }

            public function fetch(): array
            {
                return [];
            }
        };

        $registry = new WidgetRegistry([$fakeWeather, $fakeGmail]);

        self::assertSame(WidgetMetadata::ORDER, $registry->allIds());
        self::assertTrue($registry->has('weather'));
        self::assertFalse($registry->has('inconnu'));
        self::assertSame(WidgetMetadata::TITLES['weather'], $registry->title('weather'));
        self::assertSame(900, $registry->defaultInterval('weather'));
        self::assertSame($fakeGmail, $registry->connector('gmail'));
        self::assertSame($fakeWeather, $registry->connector('weather'));

        $this->expectException(InvalidArgumentException::class);
        $registry->connector('inconnu');
    }
}
