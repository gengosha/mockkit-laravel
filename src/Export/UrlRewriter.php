<?php

namespace MockKit\Laravel\Export;

/**
 * Makes URLs that point at the render URL root-relative.
 */
class UrlRewriter
{
    /** @var string */
    private $pattern;

    public function __construct(string $renderUrl)
    {
        $host = parse_url($renderUrl, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            throw new ExportException("The render URL \"{$renderUrl}\" has no host.");
        }
        $port = parse_url($renderUrl, PHP_URL_PORT);
        $origin = preg_quote($host . ($port ? ':' . $port : ''), '~');

        // Matches "http://host", "https://host", "//host" and their JSON-escaped forms
        // ("http:\/\/host"), plus the slash that follows, if any. The lookahead keeps
        // "host.example.com" or "host:8080" from matching "host".
        $this->pattern = '~(?:https?:)?(?:\\\\?/){2}' . $origin . '(?![\w.:-])(\\\\?/)?~i';
    }

    /**
     * "http://host/a" becomes "/a", "http:\/\/host\/a" becomes "\/a", and a bare origin
     * ("http://host", "http://host?x=1") becomes "/".
     */
    public function rewrite(string $content): string
    {
        return (string) preg_replace_callback($this->pattern, function (array $match) {
            if (isset($match[1]) && $match[1] !== '') {
                return $match[1];
            }

            return strpos($match[0], '\\/') !== false ? '\\/' : '/';
        }, $content);
    }
}
