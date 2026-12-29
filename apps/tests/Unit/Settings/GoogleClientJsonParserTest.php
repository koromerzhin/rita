<?php

declare(strict_types=1);

namespace App\Tests\Unit\Settings;

use App\Settings\GoogleClientJsonParser;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class GoogleClientJsonParserTest extends TestCase
{
    public function testParseWebEtFallbackInstalled(): void
    {
        $parser = new GoogleClientJsonParser();
        self::assertSame(['clientId' => 'w123', 'clientSecret' => 's456'], $parser->parse('{"web":{"client_id":"w123","client_secret":"s456"}}'));
        self::assertSame(['clientId' => 'i1', 'clientSecret' => 'is1'], $parser->parse('{"installed":{"client_id":"i1","client_secret":"is1"}}'));
    }

    public function testJsonInvalideOuSansSecretLeveException(): void
    {
        $parser = new GoogleClientJsonParser();
        foreach (['not json', '{"web":{"client_id":"x"}}', '{"foo":1}'] as $raw) {
            try {
                $parser->parse($raw);
                self::fail('InvalidArgumentException attendue');
            } catch (InvalidArgumentException $e) {
                self::assertSame('Fichier client_secret.json invalide ou incomplet', $e->getMessage());
            }
        }
    }
}
