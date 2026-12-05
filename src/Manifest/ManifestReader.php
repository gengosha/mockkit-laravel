<?php

namespace MockKit\Laravel\Manifest;

class ManifestReader
{
    public function read(string $path): Manifest
    {
        if (! is_file($path)) {
            throw new ManifestException(
                "mockkit.json was not found at {$path}. Run `npx @mockkit/cli init` in the project root first."
            );
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            throw new ManifestException("{$path} is not valid JSON: " . json_last_error_msg());
        }

        $sitemap = isset($data['sitemap']) ? $data['sitemap'] : [];
        if (! is_array($sitemap)) {
            throw new ManifestException("\"sitemap\" in {$path} must be an array.");
        }

        $distDir = null;
        if (isset($data['build']['distDir']) && is_string($data['build']['distDir'])) {
            $distDir = $data['build']['distDir'];
        }

        $name = isset($data['name']) && is_string($data['name']) ? $data['name'] : '';

        return new Manifest(realpath($path) ?: $path, $name, $distDir, $this->collectPagePaths($sitemap, $path));
    }

    /**
     * @return string[]
     */
    private function collectPagePaths(array $items, string $manifestPath): array
    {
        $paths = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['type'])) {
                continue;
            }

            if ($item['type'] === 'page') {
                if (! isset($item['path']) || ! is_string($item['path']) || $item['path'] === '') {
                    $name = isset($item['name']) ? $item['name'] : '(unnamed)';
                    throw new ManifestException("Page \"{$name}\" in {$manifestPath} has no path.");
                }
                $paths[] = $item['path'];
            } elseif ($item['type'] === 'group' && isset($item['content']) && is_array($item['content'])) {
                foreach ($this->collectPagePaths($item['content'], $manifestPath) as $path) {
                    $paths[] = $path;
                }
            }
        }

        return $paths;
    }
}
