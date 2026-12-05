<?php

namespace MockKit\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;

/**
 * Makes pages viewed through the MockKit viewer (`mockkit dev`) link back into the viewer.
 *
 * The viewer proxies requests to the application with Host rewritten to the application's own address
 * (for example localhost:8000), so URLs built from the request would leave the viewer. The viewer sends
 * the origin the browser sees in the X-MockKit-Origin header; this middleware makes the request look as
 * if it had arrived there, so url(), route(), asset(), redirects and back() all point into the viewer.
 *
 * It only acts in the "local" environment.
 */
class UseViewerOrigin
{
    const HEADER = 'X-MockKit-Origin';

    /** @var Application */
    private $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    /**
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if ($this->app->environment('local') && $this->app['config']->get('mockkit.dev.viewer_origin', true)) {
            $origin = self::parseOrigin($request->headers->get(self::HEADER));
            if ($origin !== null) {
                $this->apply($request, $origin);
            }
        }

        return $next($request);
    }

    /**
     * "http://localhost:8787" => ['scheme' => 'http', 'host' => 'localhost', 'port' => 8787]. Anything
     * that is not a bare http(s) origin gives null.
     *
     * @param mixed $value
     * @return array{scheme: string, host: string, port: int|null}|null
     */
    public static function parseOrigin($value): ?array
    {
        if (! is_string($value) || $value === '' || preg_match('/[\s\x00-\x1f\x7f]/', $value)) {
            return null;
        }

        $parts = parse_url($value);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        foreach (['user', 'pass', 'query', 'fragment'] as $key) {
            if (isset($parts[$key])) {
                return null;
            }
        }
        if (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') {
            return null;
        }
        if (! preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9.-]+)$/i', $parts['host'])) {
            return null;
        }

        return [
            'scheme' => $scheme,
            'host' => strtolower($parts['host']),
            'port' => isset($parts['port']) ? (int) $parts['port'] : null,
        ];
    }

    /**
     * @param array{scheme: string, host: string, port: int|null} $origin
     */
    private function apply(Request $request, array $origin)
    {
        $upstreamRoot = $request->getSchemeAndHttpHost();

        $defaultPort = $origin['scheme'] === 'https' ? 443 : 80;
        $port = $origin['port'] !== null ? $origin['port'] : $defaultPort;
        $hostHeader = $origin['host'] . ($port !== $defaultPort ? ':' . $port : '');

        $request->headers->set('HOST', $hostHeader);
        $request->server->set('HTTP_HOST', $hostHeader);
        $request->server->set('SERVER_NAME', $origin['host']);
        $request->server->set('SERVER_PORT', $port);
        if ($origin['scheme'] === 'https') {
            $request->server->set('HTTPS', 'on');
        } else {
            $request->server->remove('HTTPS');
        }

        // The viewer sends the address of the page the request came from on the application's own
        // origin; move it to the viewer so that redirect()->back() stays inside the viewer.
        $viewerRoot = $request->getSchemeAndHttpHost();
        foreach (['referer', 'origin'] as $name) {
            $value = $request->headers->get($name);
            if (is_string($value) && self::startsWithRoot($value, $upstreamRoot)) {
                $request->headers->set($name, $viewerRoot . substr($value, strlen($upstreamRoot)));
            }
        }

        // The URL generator caches the root and scheme of the request.
        $this->app['url']->setRequest($request);
    }

    private static function startsWithRoot(string $value, string $root): bool
    {
        if (strncasecmp($value, $root, strlen($root)) !== 0) {
            return false;
        }
        $next = substr($value, strlen($root), 1);

        return $next === '' || $next === false || in_array($next, ['/', '?', '#'], true);
    }
}
