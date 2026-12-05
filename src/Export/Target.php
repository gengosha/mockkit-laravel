<?php

namespace MockKit\Laravel\Export;

/**
 * One page to export.
 */
class Target
{
    const STATE_SEGMENT = '__state';

    /** @var string */
    private $path;

    /** @var string */
    private $basePath;

    /** @var string|null */
    private $state;

    private function __construct(string $path, string $basePath, ?string $state)
    {
        $this->path = $path;
        $this->basePath = $basePath;
        $this->state = $state;
    }

    /**
     * @param string $path A normalized path (see TargetCollector::normalize()).
     */
    public static function fromPath(string $path): self
    {
        $pattern = '#^(.*?)/' . preg_quote(self::STATE_SEGMENT, '#') . '/([^/]+)$#';
        if (preg_match($pattern, $path, $matches)) {
            return new self($path, $matches[1] === '' ? '/' : $matches[1], $matches[2]);
        }

        return new self($path, $path, null);
    }

    /**
     * The path the page is exported to (and listed under in the sitemap).
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * The application path that is rendered. Differs from path() for state variations.
     */
    public function basePath(): string
    {
        return $this->basePath;
    }

    /**
     * The state variation name, e.g. "validation-error" for /register/__state/validation-error.
     */
    public function state(): ?string
    {
        return $this->state;
    }
}
