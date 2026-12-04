<?php

namespace MockKit\Laravel\Export;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders pages by passing requests straight to the application's HTTP kernel.
 */
class Renderer
{
    /** @var Application */
    private $app;

    /** @var string */
    private $renderUrl;

    public function __construct(Application $app, string $renderUrl)
    {
        $this->app = $app;
        $this->renderUrl = rtrim($renderUrl, '/');
    }

    /**
     * Points URL generation at the render URL and keeps sessions in memory.
     */
    public function prepare()
    {
        $config = $this->app['config'];
        $config->set('app.url', $this->renderUrl);
        $config->set('app.asset_url', null);
        $config->set('session.driver', 'array');

        URL::forceRootUrl($this->renderUrl);
        $scheme = parse_url($this->renderUrl, PHP_URL_SCHEME);
        if (is_string($scheme)) {
            URL::forceScheme($scheme);
        }
    }

    public function get(string $path, array $query = []): Response
    {
        return $this->handle(Request::create($this->renderUrl . $path, 'GET', $query));
    }

    public function handle(Request $request): Response
    {
        /** @var HttpKernel $kernel */
        $kernel = $this->app->make(HttpKernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    /**
     * Empties the session so that flashed data, errors and old input do not leak into the next page.
     *
     * The store is emptied rather than recreated (SessionManager::forgetDrivers()): the redirector
     * keeps the original "session.store" instance, so redirect()->withErrors() and with() would
     * otherwise flash into a store that later requests no longer read.
     */
    public function resetSession()
    {
        if ($this->app->bound('session')) {
            $this->app['session']->driver()->invalidate();
        }
    }
}
