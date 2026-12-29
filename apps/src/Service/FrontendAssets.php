<?php

namespace App\Service;

class FrontendAssets
{
    public function __construct(private readonly string $projectDir)
    {
    }

    /**
     * @return array{js: list<string>, css: list<string>}
     */
    public function getEntryAssets(): array
    {
        $manifestFile = $this->projectDir.'/public/build/.vite/manifest.json';
        if (!is_file($manifestFile)) {
            return ['js' => [], 'css' => []];
        }

        $manifest = json_decode((string) file_get_contents($manifestFile), true);
        if (!is_array($manifest) || !isset($manifest['main.ts']) || !is_array($manifest['main.ts'])) {
            return ['js' => [], 'css' => []];
        }

        $entry = $manifest['main.ts'];
        $js = isset($entry['file']) && is_string($entry['file']) ? ['/build/'.ltrim($entry['file'], '/')] : [];
        $css = [];
        foreach (($entry['css'] ?? []) as $file) {
            if (is_string($file)) {
                $css[] = '/build/'.ltrim($file, '/');
            }
        }

        return ['js' => $js, 'css' => $css];
    }
}
