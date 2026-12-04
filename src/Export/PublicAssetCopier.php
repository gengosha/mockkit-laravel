<?php

namespace MockKit\Laravel\Export;

use FilesystemIterator;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Copies the public directory (built assets, images, ...) to the output directory.
 */
class PublicAssetCopier
{
    /**
     * @param string[] $exclude Wildcards relative to the public directory, e.g. "index.php", "storage/private/*".
     * @return int The number of copied files.
     */
    public function copy(string $publicPath, OutputWriter $writer, array $exclude): int
    {
        if (! is_dir($publicPath)) {
            return 0;
        }

        $root = rtrim(realpath($publicPath) ?: $publicPath, '/');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $root,
                FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS
            ),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        $count = 0;
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if (! $file->isFile()) {
                continue;
            }

            $relative = ltrim(substr($file->getPathname(), strlen($root)), '/');
            if ($exclude !== [] && Str::is($exclude, $relative)) {
                continue;
            }

            $writer->copy($file->getPathname(), $relative);
            $count++;
        }

        return $count;
    }
}
