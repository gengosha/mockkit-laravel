<?php

namespace MockKit\Laravel\Console;

use Illuminate\Console\Command;
use MockKit\Laravel\Export\ExportException;
use MockKit\Laravel\Export\Exporter;
use MockKit\Laravel\Manifest\ManifestException;

class ExportCommand extends Command
{
    protected $signature = 'mockkit:export
        {--path=* : Export only these paths}
        {--output= : Output directory (defaults to "build.distDir" in mockkit.json)}
        {--dry-run : List the files that would be written without writing anything}
        {--strict : Treat warnings as errors}';

    protected $description = 'Export the pages listed in mockkit.json as a static site for MockKit';

    public function handle(Exporter $exporter): int
    {
        try {
            $result = $exporter->export((array) $this->laravel['config']->get('mockkit', []), [
                'only' => (array) $this->option('path'),
                'output' => $this->option('output'),
                'dry_run' => (bool) $this->option('dry-run'),
                'strict' => (bool) $this->option('strict'),
            ]);
        } catch (ExportException $e) {
            $this->error($e->getMessage());

            return 1;
        } catch (ManifestException $e) {
            $this->error($e->getMessage());

            return 1;
        }

        $dryRun = (bool) $this->option('dry-run');
        foreach ($result->pages() as $page) {
            $status = $page['status'] !== null ? (string) $page['status'] : ($dryRun && $page['file'] !== null ? 'plan' : '---');
            $this->line(sprintf('  %-4s %s -> %s', $status, $page['path'], $page['file'] === null ? '(not written)' : $page['file']));
        }

        foreach ($result->warnings() as $warning) {
            $this->warn('Warning: ' . ($warning['path'] !== null ? "{$warning['path']}: " : '') . $warning['message']);
        }
        foreach ($result->errors() as $error) {
            $this->error('Error: ' . ($error['path'] !== null ? "{$error['path']}: " : '') . $error['message']);
        }

        $written = count(array_filter($result->pages(), function (array $page) {
            return $page['file'] !== null;
        }));
        $summary = $dryRun
            ? sprintf('%d page(s) would be written to %s.', $written, $result->outputDir())
            : sprintf('%d page(s) and %d public file(s) written to %s.', $written, $result->copiedFiles(), $result->outputDir());

        if ($result->hasErrors()) {
            $this->error(sprintf('%s %d error(s).', $summary, count($result->errors())));

            return 1;
        }

        $this->info($summary);

        return 0;
    }
}
