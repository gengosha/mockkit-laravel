<?php

namespace MockKit\Laravel\Support;

use Closure;
use Illuminate\Contracts\Container\Container;

/**
 * Turns configuration values into callables without requiring closures in config files
 * (closures break `php artisan config:cache`).
 */
class CallableResolver
{
    /**
     * Whether the value is meant as a callable: a closure, [class, method], "Class@method"
     * or the name of an invokable class.
     *
     * @param mixed $value
     */
    public static function isCallableSpec($value): bool
    {
        if ($value instanceof Closure) {
            return true;
        }

        if (is_array($value)) {
            return count($value) === 2 && isset($value[0], $value[1]) && is_string($value[1]);
        }

        if (is_string($value)) {
            if (strpos($value, '@') !== false) {
                return class_exists(substr($value, 0, strpos($value, '@')));
            }

            return class_exists($value) && method_exists($value, '__invoke');
        }

        return false;
    }

    /**
     * Calls the callable spec through the container, so that dependencies are injected.
     *
     * @param mixed $spec
     * @return mixed
     */
    public static function call(Container $container, $spec, array $parameters = [])
    {
        if (is_string($spec) && strpos($spec, '@') === false) {
            $spec = [$container->make($spec), '__invoke'];
        } elseif (is_array($spec) && is_string($spec[0]) && ! self::isStatic($spec[0], $spec[1])) {
            $spec = [$container->make($spec[0]), $spec[1]];
        }

        return $container->call($spec, $parameters);
    }

    private static function isStatic(string $class, string $method): bool
    {
        if (! method_exists($class, $method)) {
            return false;
        }

        return (new \ReflectionMethod($class, $method))->isStatic();
    }
}
