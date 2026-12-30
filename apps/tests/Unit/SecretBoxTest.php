<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Security\SecretBox;
use PHPUnit\Framework\TestCase;

final class SecretBoxTest extends TestCase
{
    public function testAllerRetourEtAleatoire(): void
    {
        $box = new SecretBox('cle-test-rita');
        $valeurs = [
            'mon-token-secret',
            'Jeton avec accents éàç — « google » • ' . str_repeat('éà', 1000),
        ];

        foreach ($valeurs as $v) {
            $enc = $box->encrypt($v);
            self::assertNotSame($v, $enc);
            self::assertSame($v, $box->decrypt($enc));
            self::assertNotSame($enc, $box->encrypt($v));
        }
    }

    public function testCleDifferentEtAlterationLeventRuntimeException(): void
    {
        $box = new SecretBox('bonne-cle');
        $enc = $box->encrypt('mon-token-secret');

        $this->expectException(\RuntimeException::class);
        (new SecretBox('autre-cle'))->decrypt($enc);
    }

    public function testBase64AltereLeveRuntimeException(): void
    {
        $box = new SecretBox('bonne-cle');
        $enc = $box->encrypt('mon-token-secret');
        $raw = base64_decode($enc, true);
        self::assertIsString($raw);
        $raw[10] = $raw[10] === 'a' ? 'b' : 'a';
        $tampered = base64_encode($raw);

        $this->expectException(\RuntimeException::class);
        $box->decrypt($tampered);
    }
}
