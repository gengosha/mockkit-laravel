<?php

namespace MockKit\Laravel\Export;

/**
 * The "states" config: page path => state name => state.
 */
class StateRegistry
{
    /** @var array<string, array<string, mixed>> Normalized page path => state name => raw state. */
    private $states = [];

    /**
     * @param mixed $config The "states" config.
     * @throws ExportException when the config is not shaped as page path => state name => state.
     */
    public function __construct($config, TargetCollector $collector)
    {
        if ($config === null) {
            return;
        }
        if (! is_array($config)) {
            throw new ExportException('The "states" config must map page paths to their states.');
        }

        foreach ($config as $path => $states) {
            $basePath = $collector->normalize((string) $path);
            if (! is_array($states)) {
                throw new ExportException("The states of {$basePath} must map state names to states.");
            }
            foreach ($states as $name => $state) {
                $name = (string) $name;
                if ($name === '' || $name === '.' || $name === '..' || strpos($name, '/') !== false || strpos($name, '?') !== false || strpos($name, '#') !== false) {
                    throw new ExportException("\"{$name}\" cannot be used as a state name of {$basePath}: it must be a single path segment.");
                }
                $this->states[$basePath][$name] = $state;
            }
        }
    }

    /**
     * The paths the configured states are exported to, e.g. "/register/__state/validation-error".
     *
     * @return string[]
     */
    public function paths(): array
    {
        $paths = [];
        foreach ($this->states as $basePath => $states) {
            foreach (array_keys($states) as $name) {
                $paths[] = self::pathFor($basePath, (string) $name);
            }
        }

        return $paths;
    }

    /**
     * @throws ExportException when the state is not configured or is invalid.
     */
    public function find(Target $target): StateSpec
    {
        $basePath = $target->basePath();
        $name = (string) $target->state();

        if (! isset($this->states[$basePath]) || ! array_key_exists($name, $this->states[$basePath])) {
            throw new ExportException(sprintf(
                'The state "%s" is not defined. Add it to the "states" config under "%s".',
                $name,
                $basePath
            ));
        }

        try {
            return StateSpec::fromConfig($basePath, $name, $this->states[$basePath][$name]);
        } catch (ExportException $e) {
            throw new ExportException("Invalid state \"{$name}\" of {$basePath}: {$e->getMessage()}");
        }
    }

    public static function pathFor(string $basePath, string $name): string
    {
        return rtrim($basePath, '/') . '/' . Target::STATE_SEGMENT . '/' . $name;
    }
}
