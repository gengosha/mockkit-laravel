<?php

namespace MockKit\Laravel\Export;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use MockKit\Laravel\Support\CallableResolver;

/**
 * Logs a user in for one page and logs them out again, the way actingAs() does in tests.
 */
class AuthApplier
{
    /** @var Application */
    private $app;

    /** @var array */
    private $config;

    /** @var string|null */
    private $originalDefaultGuard;

    /** @var string[] */
    private $usedGuards = [];

    public function __construct(Application $app, array $config)
    {
        $this->app = $app;
        $this->config = $config;
        $this->originalDefaultGuard = $app['config']->get('auth.defaults.guard');
    }

    /**
     * Resolves the "auth" settings for the page: the global ones, overridden by "pages.{path}.auth"
     * (the state's own path first, then the page's), then by the state's "auth".
     *
     * @return array{guard: string|null, user: mixed}
     */
    public function settingsFor(Target $target, ?StateSpec $state = null): array
    {
        $settings = [
            'guard' => isset($this->config['auth']['guard']) ? $this->config['auth']['guard'] : null,
            'user' => isset($this->config['auth']['user']) ? $this->config['auth']['user'] : null,
        ];

        $pages = isset($this->config['pages']) && is_array($this->config['pages']) ? $this->config['pages'] : [];
        foreach ([$target->path(), $target->basePath()] as $key) {
            if (isset($pages[$key]['auth']) && is_array($pages[$key]['auth'])) {
                foreach (['guard', 'user'] as $name) {
                    if (array_key_exists($name, $pages[$key]['auth'])) {
                        $settings[$name] = $pages[$key]['auth'][$name];
                    }
                }
                break;
            }
        }

        if ($state !== null && $state->auth() !== null) {
            foreach ($state->auth() as $name => $value) {
                $settings[$name] = $value;
            }
        }

        return $settings;
    }

    /**
     * @throws ExportException when the configured user cannot be resolved.
     */
    public function apply(Target $target, ?StateSpec $state = null)
    {
        $settings = $this->settingsFor($target, $state);
        if ($settings['user'] === null) {
            return;
        }

        $auth = $this->app['auth'];
        $guardName = $settings['guard'] !== null ? $settings['guard'] : $this->originalDefaultGuard;
        $guard = $auth->guard($guardName);

        $user = $this->resolveUser($settings['user'], $guard);
        if (! $user instanceof Authenticatable) {
            throw new ExportException(sprintf(
                'Could not resolve the user to log in as (%s) for the "%s" guard.',
                is_scalar($settings['user']) ? var_export($settings['user'], true) : gettype($settings['user']),
                $guardName
            ));
        }

        $guard->setUser($user);
        $auth->shouldUse($guardName);
        $this->usedGuards[] = $guardName;
    }

    /**
     * Logs out of every guard used by apply(), forgets every resolved guard and restores the default guard.
     *
     * This runs after every page, also when apply() logged nobody in: the page itself may have logged a
     * user in (e.g. a state that submits a login form), and guards keep that user in memory.
     */
    public function reset()
    {
        if (! $this->app->resolved('auth')) {
            return;
        }

        $auth = $this->app['auth'];
        foreach (array_unique($this->usedGuards) as $name) {
            $guard = $auth->guard($name);
            if (method_exists($guard, 'forgetUser')) {
                $guard->forgetUser();
            }
        }
        $auth->forgetGuards();
        if ($this->originalDefaultGuard !== null) {
            $auth->shouldUse($this->originalDefaultGuard);
        }
        $this->usedGuards = [];
    }

    /**
     * @param mixed $spec
     * @param \Illuminate\Contracts\Auth\Guard $guard
     * @return mixed
     */
    private function resolveUser($spec, $guard)
    {
        if ($spec instanceof Authenticatable) {
            return $spec;
        }

        if (CallableResolver::isCallableSpec($spec)) {
            return CallableResolver::call($this->app, $spec);
        }

        if (is_int($spec) || is_string($spec)) {
            if (! method_exists($guard, 'getProvider')) {
                throw new ExportException(
                    'The guard has no user provider; give the user as a callable instead of an identifier.'
                );
            }

            return $guard->getProvider()->retrieveById($spec);
        }

        return null;
    }
}
