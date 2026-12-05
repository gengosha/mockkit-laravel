<?php

namespace MockKit\Laravel\Tests\Unit;

use MockKit\Laravel\Manifest\Manifest;
use MockKit\Laravel\Manifest\ManifestException;
use MockKit\Laravel\Manifest\ManifestReader;
use PHPUnit\Framework\TestCase;

class ManifestReaderTest extends TestCase
{
    /** @var string */
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/mockkit-manifest-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    private function write(array $data): string
    {
        $path = $this->dir . '/mockkit.json';
        file_put_contents($path, json_encode($data));

        return $path;
    }

    public function testReadsPagePathsFromNestedGroupsInOrder()
    {
        $path = $this->write([
            'name' => 'Demo',
            'build' => ['distDir' => './out'],
            'sitemap' => [
                ['type' => 'group', 'name' => 'Home', 'content' => [
                    ['type' => 'page', 'name' => 'Top', 'path' => '/'],
                    ['type' => 'group', 'name' => 'Nested', 'content' => [
                        ['type' => 'page', 'name' => 'About', 'path' => '/about'],
                    ]],
                ]],
                ['type' => 'page', 'name' => 'Contact', 'path' => '/contact'],
            ],
        ]);

        $manifest = (new ManifestReader())->read($path);

        $this->assertSame(['/', '/about', '/contact'], $manifest->pagePaths());
        $this->assertSame('Demo', $manifest->name());
        $this->assertSame('./out', $manifest->distDir());
        $this->assertSame(realpath($this->dir), $manifest->projectRoot());
    }

    public function testFallsBackToTheDefaultDistDir()
    {
        $manifest = (new ManifestReader())->read($this->write(['name' => 'Demo', 'sitemap' => []]));

        $this->assertSame(Manifest::DEFAULT_DIST_DIR, $manifest->distDir());
        $this->assertSame([], $manifest->pagePaths());
    }

    public function testFailsWhenTheFileIsMissing()
    {
        $this->expectException(ManifestException::class);
        $this->expectExceptionMessage('npx @mockkit/cli init');

        (new ManifestReader())->read($this->dir . '/missing.json');
    }

    public function testFailsOnInvalidJson()
    {
        file_put_contents($this->dir . '/mockkit.json', '{ invalid');

        $this->expectException(ManifestException::class);
        $this->expectExceptionMessage('not valid JSON');

        (new ManifestReader())->read($this->dir . '/mockkit.json');
    }

    public function testFailsOnAPageWithoutPath()
    {
        $path = $this->write(['sitemap' => [['type' => 'page', 'name' => 'Broken']]]);

        $this->expectException(ManifestException::class);
        $this->expectExceptionMessage('"Broken"');

        (new ManifestReader())->read($path);
    }
}
