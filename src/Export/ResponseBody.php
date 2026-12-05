<?php

namespace MockKit\Laravel\Export;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResponseBody
{
    /**
     * The body of any kind of response, including file downloads and streamed responses.
     */
    public static function of(Response $response): string
    {
        if ($response instanceof BinaryFileResponse) {
            return (string) file_get_contents($response->getFile()->getPathname());
        }

        if ($response instanceof StreamedResponse) {
            ob_start();
            try {
                $response->sendContent();
            } finally {
                $content = ob_get_clean();
            }

            return (string) $content;
        }

        return (string) $response->getContent();
    }

    /**
     * Whether URLs in the body should be rewritten (HTML, XML, JSON, JavaScript, CSS, text).
     */
    public static function isText(Response $response): bool
    {
        $type = strtolower((string) $response->headers->get('Content-Type', 'text/html'));

        foreach (['text/', 'html', 'xml', 'json', 'javascript', 'css'] as $needle) {
            if (strpos($type, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    public static function isHtml(Response $response): bool
    {
        $type = strtolower((string) $response->headers->get('Content-Type', 'text/html'));

        return strpos($type, 'html') !== false;
    }
}
