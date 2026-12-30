<?php

namespace App\Tests\Unit;

use App\Service\FrontendAssets;
use PHPUnit\Framework\TestCase;

class FrontendAssetsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/rita_assets_'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            exec('rm -rf '.escapeshellarg($this->dir));
        }
    }

    public function testReturnsAssetsFromManifest(): void
    {
        mkdir($this->dir.'/public/build/.vite', 0777, true);
        file_put_contents($this->dir.'/public/build/.vite/manifest.json', json_encode([
            'main.ts' => [
                'file' => 'assets/main-AbC123.js',
                'css' => ['assets/main-XYZ.css'],
            ],
        ]));

        $assets = new FrontendAssets($this->dir);

        self::assertSame([
            'js' => ['/build/assets/main-AbC123.js'],
            'css' => ['/build/assets/main-XYZ.css'],
        ], $assets->getEntryAssets());
    }

    public function testReturnsEmptyWhenManifestMissing(): void
    {
        self::assertSame(['js' => [], 'css' => []], (new FrontendAssets($this->dir))->getEntryAssets());
    }
}
