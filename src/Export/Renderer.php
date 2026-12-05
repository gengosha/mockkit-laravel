<?php

namespace MockKit\Laravel\Export;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use MockKit\Laravel\Support\CallableResolver;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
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

    /** The number of redirects followed after a submit before giving up. */
    const MAX_REDIRECTS = 5;

    public function get(string $path, array $query = []): Response
    {
        return $this->handle(Request::create($this->renderUrl . $path, 'GET', $query));
    }

    /**
     * Renders the page, applying the state variation if one is given: query, then session, then
     * callback, then submit.
     *
     * @throws ExportException when the callback returns something other than a request.
     */
    public function render(string $path, ?StateSpec $state = null): Response
    {
        if ($state === null) {
            return $this->get($path);
        }

        if ($state->session() !== null) {
            $this->injectSession($state->session());
        }

        $submit = $state->submit();
        $request = $submit === null
            ? Request::create($this->renderUrl . $path, 'GET', $state->query())
            : $this->submitRequest($submit);

        if ($state->callback() !== null) {
            $request = $this->runCallback($state->callback(), $request);
        }

        if ($submit === null) {
            return $this->handle($request);
        }

        return $this->submit($request, $submit, $state->query());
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
     * Puts errors, old input and flash data into the session, the way withSession() does in tests:
     * StartSession merges what is already in the store into the session it starts.
     */
    private function injectSession(array $session)
    {
        $store = $this->app['session']->driver();

        if ($session['error_bags'] !== []) {
            $errors = new ViewErrorBag();
            foreach ($session['error_bags'] as $bag => $messages) {
                $errors->put($bag, new MessageBag($messages));
            }
            $store->put('errors', $errors);
        }
        if ($session['old'] !== null) {
            $store->put('_old_input', $session['old']);
        }
        foreach ($session['flash'] as $key => $value) {
            $store->put((string) $key, $value);
        }

        // Leave the data the way a real request leaves it. With "session.serialization" => "json"
        // (the default since Laravel 13), starting the session expects "errors" as an array and
        // rebuilds the ViewErrorBag from it; save() converts it.
        $store->save();
    }

    private function submitRequest(array $submit): Request
    {
        $request = Request::create($this->absolute($submit['uri']), $submit['method'], $submit['data']);
        foreach ($submit['headers'] as $name => $value) {
            $request->headers->set((string) $name, $value);
        }

        return $request;
    }

    /**
     * @param mixed $callback
     * @throws ExportException
     */
    private function runCallback($callback, Request $request): Request
    {
        $result = CallableResolver::call($this->app, $callback, [
            'request' => $request,
            Request::class => $request,
        ]);

        if ($result === null) {
            return $request;
        }
        if ($result instanceof Request) {
            return $result;
        }
        if ($result instanceof SymfonyRequest) {
            return Request::createFromBase($result);
        }

        throw new ExportException(sprintf(
            'The state callback must return nothing or a request, but returned %s.',
            is_object($result) ? get_class($result) : gettype($result)
        ));
    }

    /**
     * Opens the form page first to start a session and get the CSRF token, sends the request with
     * the token and the session cookie, then follows redirects with the same cookies.
     */
    private function submit(Request $request, array $submit, array $query): Response
    {
        $cookies = [];

        if ($submit['from'] !== null) {
            $from = $this->absolute($submit['from']);
            $formResponse = $this->handle(Request::create($from, 'GET', $query));
            $cookies = $this->mergeCookies($cookies, $formResponse);

            $token = $this->csrfToken((string) $formResponse->getContent());
            if ($token !== null && ! $request->isMethodSafe() && ! $request->request->has('_token')) {
                $request->request->set('_token', $token);
            }
            if (! $request->headers->has('referer')) {
                $request->headers->set('referer', $from);
            }
        }

        foreach ($cookies as $name => $value) {
            if (! $request->cookies->has($name)) {
                $request->cookies->set($name, $value);
            }
        }

        $response = $this->handle($request);
        $cookies = $this->mergeCookies($cookies, $response);

        $hops = 0;
        while ($submit['follow'] && $response->isRedirection() && $hops < self::MAX_REDIRECTS) {
            $location = $this->followableLocation((string) $response->headers->get('Location'));
            if ($location === null) {
                break;
            }
            $request = $this->redirectRequest($request, $response->getStatusCode(), $location, $cookies);
            $response = $this->handle($request);
            $cookies = $this->mergeCookies($cookies, $response);
            $hops++;
        }

        return $response;
    }

    /**
     * The request a browser sends for a redirect: 307 and 308 repeat the method, body and headers of the
     * previous request; other redirects become a plain GET.
     */
    private function redirectRequest(Request $previous, int $status, string $location, array $cookies): Request
    {
        if ($status !== 307 && $status !== 308) {
            return Request::create($location, 'GET', [], $cookies);
        }

        $method = $previous->getMethod();
        $request = Request::create(
            $location,
            $method,
            $method === 'GET' || $method === 'HEAD' ? [] : $previous->request->all(),
            $cookies,
            $previous->files->all(),
            [],
            $previous->getContent()
        );
        foreach ($previous->headers->all() as $name => $values) {
            if (! in_array($name, ['host', 'cookie', 'content-length'], true)) {
                $request->headers->set($name, $values);
            }
        }

        return $request;
    }

    /**
     * The token of the session the form page started, or the one in its HTML.
     */
    private function csrfToken(string $html): ?string
    {
        if ($this->app->bound('session')) {
            $token = $this->app['session']->driver()->token();
            if (is_string($token) && $token !== '') {
                return $token;
            }
        }

        if (preg_match('/<input[^>]*name=["\']_token["\'][^>]*value=["\']([^"\']+)["\']/i', $html, $matches)
            || preg_match('/<input[^>]*value=["\']([^"\']+)["\'][^>]*name=["\']_token["\']/i', $html, $matches)
            || preg_match('/<meta[^>]*name=["\']csrf-token["\'][^>]*content=["\']([^"\']+)["\']/i', $html, $matches)) {
            return html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
        }

        return null;
    }

    /**
     * Adds the cookies the response sets, and drops those it deletes (Cookie::forget() sets an expiry in the past).
     */
    private function mergeCookies(array $cookies, Response $response): array
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared() || $cookie->getValue() === null || $cookie->getValue() === '') {
                unset($cookies[$cookie->getName()]);
            } else {
                $cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $cookies;
    }

    /**
     * A redirect target on the render URL, made absolute; null for other hosts.
     */
    private function followableLocation(string $location): ?string
    {
        if ($location === '') {
            return null;
        }
        if (strpos($location, '//') === 0 || preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            $absolute = strpos($location, '//') === 0 ? 'http:' . $location : $location;
            if (strtolower((string) parse_url($absolute, PHP_URL_HOST)) !== strtolower((string) parse_url($this->renderUrl, PHP_URL_HOST))
                || parse_url($absolute, PHP_URL_PORT) !== parse_url($this->renderUrl, PHP_URL_PORT)) {
                return null;
            }

            return $absolute;
        }

        return $this->absolute($location);
    }

    private function absolute(string $uri): string
    {
        if (preg_match('#^https?://#i', $uri)) {
            return $uri;
        }

        return $this->renderUrl . '/' . ltrim($uri, '/');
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
