<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\ErrorSanitizer;
use PHPUnit\Framework\TestCase;

final class ErrorSanitizerTest extends TestCase
{
    public function testSupprimeQueryStringApiKeyEtBearer(): void
    {
        $s = new ErrorSanitizer();

        $out = $s->sanitize('Client error: GET https://libraries.io/api/npm/vue?api_key=supersecreta 401 api_key=supersecreta');
        self::assertStringNotContainsString('supersecreta', $out);
        self::assertStringNotContainsString('?', $out);
        self::assertStringNotContainsString('api_key=', $out);

        $outBearer = $s->sanitize('Request failed with Authorization: Bearer ghp_abcdef123456 header');
        self::assertStringNotContainsString('ghp_abcdef123456', $outBearer);

        $outToken = $s->sanitize('failed access_token=ya29.secretval&x=1');
        self::assertStringNotContainsString('ya29.secretval', $outToken);
    }

    public function testTronqueA300CaracteresEtNettoieRetoursLigne(): void
    {
        $s = new ErrorSanitizer();
        $out = $s->sanitize("ligne1\n\n\n" . str_repeat('a', 600));
        self::assertLessThanOrEqual(300, mb_strlen($out));
        self::assertStringNotContainsString("\n", $out);
    }
}
