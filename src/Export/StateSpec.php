<?php

namespace MockKit\Laravel\Export;

use MockKit\Laravel\Support\CallableResolver;

/**
 * A validated state variation from the "states" config, e.g. "validation-error" of /register.
 *
 * The parts are applied in this order: query, session, callback, submit.
 */
class StateSpec
{
    const KEYS = ['query', 'session', 'callback', 'submit', 'auth'];
    const SESSION_KEYS = ['errors', 'error_bags', 'old', 'flash'];
    const SUBMIT_KEYS = ['method', 'uri', 'data', 'from', 'follow', 'headers'];
    const AUTH_KEYS = ['guard', 'user'];

    /** @var string */
    private $name;

    /** @var array */
    private $query;

    /** @var array|null */
    private $session;

    /** @var mixed */
    private $callback;

    /** @var array|null */
    private $submit;

    /** @var array|null */
    private $auth;

    private function __construct(string $name, array $query, ?array $session, $callback, ?array $submit, ?array $auth)
    {
        $this->name = $name;
        $this->query = $query;
        $this->session = $session;
        $this->callback = $callback;
        $this->submit = $submit;
        $this->auth = $auth;
    }

    /**
     * @param string $basePath The normalized path of the page the state belongs to.
     * @param mixed  $raw      The value from the config.
     * @throws ExportException when the value is not a valid state.
     */
    public static function fromConfig(string $basePath, string $name, $raw): self
    {
        if (! is_array($raw)) {
            throw new ExportException('The state must be an array with "query", "session", "callback" or "submit".');
        }
        self::assertKeys($raw, self::KEYS, 'the state');

        $query = [];
        if (isset($raw['query'])) {
            if (! is_array($raw['query'])) {
                throw new ExportException('"query" must be an array of query string parameters.');
            }
            $query = $raw['query'];
        }

        $session = null;
        if (isset($raw['session'])) {
            $session = self::parseSession($raw['session']);
        }

        $callback = null;
        if (isset($raw['callback'])) {
            if (! CallableResolver::isCallableSpec($raw['callback'])) {
                throw new ExportException('"callback" must be [Class::class, \'method\'], \'Class@method\' or an invokable class name.');
            }
            $callback = $raw['callback'];
        }

        $submit = null;
        if (isset($raw['submit'])) {
            $submit = self::parseSubmit($basePath, $raw['submit']);
        }

        $auth = null;
        if (array_key_exists('auth', $raw)) {
            if (! is_array($raw['auth'])) {
                throw new ExportException('"auth" must be an array with "guard" and/or "user".');
            }
            self::assertKeys($raw['auth'], self::AUTH_KEYS, '"auth"');
            $auth = $raw['auth'];
        }

        if ($query === [] && $session === null && $callback === null && $submit === null) {
            throw new ExportException('The state has nothing to apply. Give it "query", "session", "callback" or "submit".');
        }

        return new self($name, $query, $session, $callback, $submit, $auth);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function query(): array
    {
        return $this->query;
    }

    /**
     * @return array{errors: array, error_bags: array, old: array|null, flash: array}|null
     */
    public function session(): ?array
    {
        return $this->session;
    }

    /**
     * @return mixed A callable spec, or null.
     */
    public function callback()
    {
        return $this->callback;
    }

    /**
     * @return array{method: string, uri: string, data: array, from: string|null, follow: bool, headers: array}|null
     */
    public function submit(): ?array
    {
        return $this->submit;
    }

    /**
     * @return array|null "guard" and/or "user" overriding the page's settings, or null.
     */
    public function auth(): ?array
    {
        return $this->auth;
    }

    /**
     * @param mixed $raw
     */
    private static function parseSession($raw): array
    {
        if (! is_array($raw)) {
            throw new ExportException('"session" must be an array with "errors", "error_bags", "old" or "flash".');
        }
        self::assertKeys($raw, self::SESSION_KEYS, '"session"');

        $errorBags = [];
        if (isset($raw['error_bags'])) {
            if (! is_array($raw['error_bags'])) {
                throw new ExportException('"session.error_bags" must map bag names to arrays of messages.');
            }
            foreach ($raw['error_bags'] as $bag => $messages) {
                $errorBags[(string) $bag] = self::messages($messages, "session.error_bags.{$bag}");
            }
        }
        if (isset($raw['errors'])) {
            $errorBags['default'] = self::messages($raw['errors'], 'session.errors');
        }

        foreach (['old', 'flash'] as $key) {
            if (isset($raw[$key]) && ! is_array($raw[$key])) {
                throw new ExportException("\"session.{$key}\" must be an array.");
            }
        }

        return [
            'error_bags' => $errorBags,
            'old' => isset($raw['old']) ? $raw['old'] : null,
            'flash' => isset($raw['flash']) ? $raw['flash'] : [],
        ];
    }

    /**
     * Field => message or list of messages. A message for every field is turned into a list.
     *
     * @param mixed $raw
     * @return array<string, string[]>
     */
    private static function messages($raw, string $key): array
    {
        if (! is_array($raw)) {
            throw new ExportException("\"{$key}\" must map field names to messages.");
        }

        $messages = [];
        foreach ($raw as $field => $value) {
            $messages[(string) $field] = array_map('strval', is_array($value) ? array_values($value) : [$value]);
        }

        return $messages;
    }

    /**
     * @param mixed $raw
     */
    private static function parseSubmit(string $basePath, $raw): array
    {
        if (! is_array($raw)) {
            throw new ExportException('"submit" must be an array with "method", "uri" and "data".');
        }
        self::assertKeys($raw, self::SUBMIT_KEYS, '"submit"');

        foreach (['data', 'headers'] as $key) {
            if (isset($raw[$key]) && ! is_array($raw[$key])) {
                throw new ExportException("\"submit.{$key}\" must be an array.");
            }
        }

        $from = array_key_exists('from', $raw) ? $raw['from'] : $basePath;
        if ($from !== null && $from !== false && ! is_string($from)) {
            throw new ExportException('"submit.from" must be a path, or false to submit without opening a page first.');
        }

        return [
            'method' => strtoupper(isset($raw['method']) ? (string) $raw['method'] : 'POST'),
            'uri' => isset($raw['uri']) ? (string) $raw['uri'] : $basePath,
            'data' => isset($raw['data']) ? $raw['data'] : [],
            'from' => is_string($from) && $from !== '' ? $from : null,
            'follow' => array_key_exists('follow', $raw) ? (bool) $raw['follow'] : true,
            'headers' => isset($raw['headers']) ? $raw['headers'] : [],
        ];
    }

    private static function assertKeys(array $raw, array $allowed, string $where)
    {
        $unknown = array_diff(array_keys($raw), $allowed);
        if ($unknown !== []) {
            throw new ExportException(sprintf(
                'Unknown key%s %s in %s. Use %s.',
                count($unknown) > 1 ? 's' : '',
                '"' . implode('", "', $unknown) . '"',
                $where,
                '"' . implode('", "', $allowed) . '"'
            ));
        }
    }
}
