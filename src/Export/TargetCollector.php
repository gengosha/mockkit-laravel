<?php

namespace MockKit\Laravel\Export;

use Illuminate\Support\Str;
use MockKit\Laravel\Manifest\Manifest;

class TargetCollector
{
    /**
     * @param string[] $extraPaths "paths" from the config.
     * @param string[] $exclude    "exclude" from the config (wildcards allowed).
     * @param string[] $only       Restrict to these paths (the --path option). Empty means all.
     * @return Target[]
     */
    public function collect(Manifest $manifest, array $extraPaths, array $exclude, array $only = []): array
    {
        $only = array_map([$this, 'normalize'], $only);
        $exclude = array_map([$this, 'normalize'], $exclude);

        $targets = [];
        foreach (array_merge($manifest->pagePaths(), $extraPaths) as $rawPath) {
            $path = $this->normalize($rawPath);
            if (isset($targets[$path])) {
                continue;
            }
            if (Str::is($exclude, $path)) {
                continue;
            }
            if ($only !== [] && ! in_array($path, $only, true)) {
                continue;
            }
            $targets[$path] = Target::fromPath($path);
        }

        return array_values($targets);
    }

    /**
     * "/about/", "about" and "/about?x=1#top" all become "/about". The root stays "/".
     */
    public function normalize(string $path): string
    {
        $path = preg_replace('/[?#].*$/', '', trim($path));
        $path = '/' . trim($path, '/');

        return preg_replace('#/{2,}#', '/', $path);
    }
}
