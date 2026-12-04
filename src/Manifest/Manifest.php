<?php

namespace MockKit\Laravel\Manifest;

/**
 * The parts of mockkit.json that the exporter needs.
 */
class Manifest
{
    const DEFAULT_DIST_DIR = '.mockkit/dist';

    /** @var string */
    private $path;

    /** @var string */
    private $name;

    /** @var string|null */
    private $distDir;

    /** @var string[] */
    private $pagePaths;

    /**
     * @param string[] $pagePaths
     */
    public function __construct(string $path, string $name, ?string $distDir, array $pagePaths)
    {
        $this->path = $path;
        $this->name = $name;
        $this->distDir = $distDir;
        $this->pagePaths = $pagePaths;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * The directory that holds mockkit.json.
     */
    public function projectRoot(): string
    {
        return dirname($this->path);
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * "build.distDir" as written in mockkit.json, or the default.
     */
    public function distDir(): string
    {
        return $this->distDir !== null && $this->distDir !== '' ? $this->distDir : self::DEFAULT_DIST_DIR;
    }

    /**
     * Paths of every page in the sitemap, in sitemap order.
     *
     * @return string[]
     */
    public function pagePaths(): array
    {
        return $this->pagePaths;
    }
}
