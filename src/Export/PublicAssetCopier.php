<?php

namespace MockKit\Laravel\Export;

use Illuminate\Support\Str;

/**
 * Copies the public directory (built assets, images, ...) to the output directory.
 *
 * Symbolically linked directories, such as public/storage from `php artisan storage:link`, are skipped
 * unless $followSymlinks is set: they often hold uploaded files that do not belong in a published mockup.
 * Linked files are always copied.
 */
class PublicAssetCopier
{
    /** @var string[] Paths of the linked directories the last copy() skipped, relative to the public directory. */
    private $skippedLinks = [];

    /** @var array<string, true> Real paths of the directory being copied and its ancestors. */
    private $visited = [];

    /**
     * @param string[] $exclude Wildcards relative to the public directory, e.g. "index.php", "storage/private/*".
     * @return int The number of copied files.
     */
    public function copy(string $publicPath, OutputWriter $writer, array $exclude, bool $followSymlinks = false): int
    {
        $this->skippedLinks = [];
        $this->visited = [];

        if (! is_dir($publicPath)) {
            return 0;
        }

        $root = rtrim(realpath($publicPath) ?: $publicPath, '/');

        return $this->copyDirectory($root, '', $writer, $exclude, $followSymlinks);
    }

    /**
     * The linked directories the last copy() skipped (not those matched by an exclusion), e.g. ["storage"].
     *
     * @return string[]
     */
    public function skippedLinks(): array
    {
        return $this->skippedLinks;
    }

    private function copyDirectory(string $dir, string $relativeDir, OutputWriter $writer, array $exclude, bool $followSymlinks): int
    {
        $real = realpath($dir);
        if ($real === false || isset($this->visited[$real])) {
            // A link back to a directory that contains it: following it would never end. Two links to the
            // same directory side by side are both copied, as each is a URL of its own.
            return 0;
        }

        $entries = scandir($dir);
        if ($entries === false) {
            return 0;
        }

        $this->visited[$real] = true;
        try {
            return $this->copyEntries($dir, $relativeDir, $entries, $writer, $exclude, $followSymlinks);
        } finally {
            unset($this->visited[$real]);
        }
    }

    /**
     * @param string[] $entries
     */
    private function copyEntries(string $dir, string $relativeDir, array $entries, OutputWriter $writer, array $exclude, bool $followSymlinks): int
    {
        $count = 0;
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . '/' . $entry;
            $relative = $relativeDir === '' ? $entry : $relativeDir . '/' . $entry;

            if (is_dir($path)) {
                if (is_link($path) && ! $followSymlinks) {
                    if (! $this->isExcluded($exclude, $relative) && ! $this->isExcluded($exclude, $relative . '/')) {
                        $this->skippedLinks[] = $relative;
                    }
                    continue;
                }
                $count += $this->copyDirectory($path, $relative, $writer, $exclude, $followSymlinks);
                continue;
            }

            if (! is_file($path) || $this->isExcluded($exclude, $relative)) {
                continue;
            }

            $writer->copy($path, $relative);
            $count++;
        }

        return $count;
    }

    private function isExcluded(array $exclude, string $relative): bool
    {
        return $exclude !== [] && Str::is($exclude, $relative);
    }
}
