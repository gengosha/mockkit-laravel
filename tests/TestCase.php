<?php

namespace MockKit\Laravel\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use MockKit\Laravel\MockKitServiceProvider;
use MockKit\Laravel\Tests\Fixtures\User;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /** @var string A temporary project root that holds mockkit.json and the public directory. */
    protected $projectRoot;

    protected function setUp(): void
    {
        $this->projectRoot = sys_get_temp_dir() . '/mockkit-laravel-test-' . bin2hex(random_bytes(6));
        mkdir($this->projectRoot . '/public/css', 0777, true);
        file_put_contents($this->projectRoot . '/public/css/app.css', 'body { color: red; }');

        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('email');
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        User::query()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        User::query()->create(['name' => 'Bob', 'email' => 'bob@example.com']);
        User::query()->create(['name' => 'Carol', 'email' => 'carol@example.com']);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->projectRoot);

        parent::tearDown();
    }

    protected function getPackageProviders($app)
    {
        return [MockKitServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('app.cipher', 'AES-256-CBC');
        $app['config']->set('app.url', 'https://real-app.example.com');
        $app['config']->set('mail.default', 'array');
        $app['config']->set('mockkit.manifest', $this->projectRoot . '/mockkit.json');
        $app['config']->set('mockkit.public.path', $this->projectRoot . '/public');

        $app['view']->addLocation(__DIR__ . '/Fixtures/views');

        $app['router']->group([], __DIR__ . '/Fixtures/routes.php');
    }

    /**
     * Writes mockkit.json with the given page paths (and optional distDir).
     *
     * @param string[] $paths
     */
    protected function writeManifest(array $paths, ?string $distDir = '.mockkit/dist')
    {
        $pages = array_map(function ($path) {
            return ['type' => 'page', 'name' => $path, 'path' => $path];
        }, $paths);

        $manifest = [
            'name' => 'Test',
            'settings' => ['path' => ['normalizeTrailingSlash' => 'preserve']],
            'sitemap' => [['type' => 'group', 'name' => 'All', 'content' => $pages]],
        ];
        if ($distDir !== null) {
            $manifest['build'] = ['distDir' => $distDir];
        }

        file_put_contents($this->projectRoot . '/mockkit.json', json_encode($manifest));
    }

    protected function outputPath(string $relative = ''): string
    {
        return $this->projectRoot . '/.mockkit/dist' . ($relative === '' ? '' : '/' . $relative);
    }

    protected function readOutput(string $relative): string
    {
        $this->assertFileExists($this->outputPath($relative));

        return (string) file_get_contents($this->outputPath($relative));
    }
}
