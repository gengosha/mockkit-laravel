<?php

namespace MockKit\Laravel\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use MockKit\Laravel\Tests\TestCase;

class InstallCommandTest extends TestCase
{
    /** @var string|null */
    private $originalGitignore;

    /** @var string */
    private $gitignore;

    /** @var string */
    private $publishedConfig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gitignore = $this->app->basePath('.gitignore');
        $this->publishedConfig = $this->app->configPath('mockkit.php');
        $this->originalGitignore = is_file($this->gitignore) ? (string) file_get_contents($this->gitignore) : null;
        @unlink($this->publishedConfig);
    }

    protected function tearDown(): void
    {
        if ($this->originalGitignore === null) {
            @unlink($this->gitignore);
        } else {
            file_put_contents($this->gitignore, $this->originalGitignore);
        }
        @unlink($this->publishedConfig);

        parent::tearDown();
    }

    public function testPublishesTheConfigAndUpdatesGitignoreOnce()
    {
        file_put_contents($this->gitignore, "/vendor\n");

        $this->assertSame(0, Artisan::call('mockkit:install'));
        $output = Artisan::output();
        $this->assertSame(0, Artisan::call('mockkit:install'));

        $this->assertFileExists($this->publishedConfig);
        $this->assertSame(
            "/vendor\n\n# MockKit\n/.mockkit/\n/public/mockkit-manifest.json\n",
            file_get_contents($this->gitignore)
        );
        $this->assertStringContainsString('npx @mockkit/cli generate', $output);
    }
}
