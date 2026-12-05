<?php

namespace MockKit\Laravel\Export;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * Keeps the export from changing anything outside the output directory: wraps the export in
 * database transactions that are rolled back, and fakes mail, notifications, queues, etc.
 */
class SideEffectGuard
{
    /** @var Application */
    private $app;

    /** @var array */
    private $config;

    /** @var \Illuminate\Database\ConnectionInterface[] */
    private $connections = [];

    public function __construct(Application $app, array $config)
    {
        $this->app = $app;
        $this->config = $config;
    }

    /**
     * @throws ExportException when a seeder fails. Call end() even then: transactions may be open.
     */
    public function begin(ExportResult $result)
    {
        $this->fake();
        $this->beginTransactions($result);
        $this->seed();
    }

    public function end()
    {
        foreach (array_reverse($this->connections) as $connection) {
            while ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        }
        $this->connections = [];
    }

    private function fake()
    {
        $fake = isset($this->config['fake']) ? $this->config['fake'] : [];

        if (! empty($fake['mail'])) {
            Mail::fake();
        }
        if (! empty($fake['notification'])) {
            Notification::fake();
        }
        if (! empty($fake['queue'])) {
            Queue::fake();
        }
        if (! empty($fake['event'])) {
            Event::fake();
        }
        if (isset($fake['http']) && $fake['http'] !== false && $fake['http'] !== null) {
            if (is_array($fake['http'])) {
                Http::fake($fake['http']);
            } else {
                Http::fake();
            }
        }
    }

    private function beginTransactions(ExportResult $result)
    {
        $names = isset($this->config['database']['transaction']) ? (array) $this->config['database']['transaction'] : [];

        foreach (array_unique($names, SORT_REGULAR) as $name) {
            $label = $name === null ? 'default' : $name;
            try {
                $connection = $this->app['db']->connection($name);
                $connection->beginTransaction();
                $this->connections[] = $connection;
            } catch (Throwable $e) {
                // Mockups often have no database at all; only pages that use it will fail.
                $result->addWarning(null, sprintf(
                    'Could not start a transaction on the "%s" database connection (%s). '
                    . 'Database writes during the export will not be rolled back.',
                    $label,
                    $e->getMessage()
                ));
            }
        }
    }

    private function seed()
    {
        $seeders = isset($this->config['database']['seeders']) ? (array) $this->config['database']['seeders'] : [];

        foreach ($seeders as $class) {
            try {
                /** @var \Illuminate\Database\Seeder $seeder */
                $seeder = $this->app->make($class);
                $seeder->setContainer($this->app);
                $seeder->__invoke();
            } catch (Throwable $e) {
                throw new ExportException(sprintf(
                    'The seeder %s failed: %s',
                    is_string($class) ? $class : gettype($class),
                    $e->getMessage()
                ), 0, $e);
            }
        }
    }
}
