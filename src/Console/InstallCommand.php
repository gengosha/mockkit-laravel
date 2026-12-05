<?php

namespace MockKit\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

class InstallCommand extends Command
{
    /**
     * Lines added to .gitignore: the default output directory and the manifest that
     * `mockkit generate` writes to the public directory.
     */
    const GITIGNORE_ENTRIES = ['/.mockkit/', '/public/mockkit-manifest.json'];

    protected $signature = 'mockkit:install {--force : Overwrite config/mockkit.php if it exists}';

    protected $description = 'Publish the MockKit config and prepare the project for mockkit:export';

    public function handle(Filesystem $files): int
    {
        $this->call('vendor:publish', [
            '--tag' => 'mockkit-config',
            '--force' => (bool) $this->option('force'),
        ]);

        $this->updateGitignore($files, $this->laravel->basePath('.gitignore'));

        if (class_exists('Livewire\Livewire') || class_exists('Livewire\LivewireManager')) {
            $this->warn('Livewire is installed. Livewire components need a server and will not work in the exported pages.');
        }
        if (class_exists('Inertia\Inertia')) {
            $this->warn('Inertia is installed. Navigation between Inertia pages needs a server and will not work in the exported pages.');
        }

        $this->line('');
        if (! $files->exists($this->laravel->basePath('mockkit.json'))) {
            $this->line('Next, create mockkit.json in the project root:');
            $this->line('  npx @mockkit/cli init');
        }
        $this->line('Then list the pages to export in the "sitemap" of mockkit.json, and run:');
        $this->line('  npx @mockkit/cli generate   # runs php artisan mockkit:export');
        $this->line('  npx @mockkit/cli publish');

        return 0;
    }

    private function updateGitignore(Filesystem $files, string $path)
    {
        $current = $files->exists($path) ? $files->get($path) : '';
        $lines = preg_split('/\r?\n/', $current);

        $missing = array_values(array_filter(self::GITIGNORE_ENTRIES, function ($entry) use ($lines) {
            return ! in_array($entry, $lines, true);
        }));
        if ($missing === []) {
            return;
        }

        $prefix = $current === '' || substr($current, -1) === "\n" ? '' : "\n";
        $files->append($path, $prefix . "\n# MockKit\n" . implode("\n", $missing) . "\n");
        $this->line('Added ' . implode(', ', $missing) . ' to .gitignore.');
    }
}
