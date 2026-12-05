<?php

namespace MockKit\Laravel\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use MockKit\Laravel\Export\ExportException;
use MockKit\Laravel\Export\OutputWriter;
use PHPUnit\Framework\TestCase;

class OutputWriterTest extends TestCase
{
    /** @var string */
    private $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/mockkit-writer-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->root);
    }

    public function testMapsPagePathsToFiles()
    {
        $this->assertSame('index.html', OutputWriter::fileForPath('/'));
        $this->assertSame('about/index.html', OutputWriter::fileForPath('/about'));
        $this->assertSame('users/1/index.html', OutputWriter::fileForPath('/users/1'));
        $this->assertSame('feed.xml', OutputWriter::fileForPath('/feed.xml'));
        $this->assertSame('v1.2/about/index.html', OutputWriter::fileForPath('/v1.2/about'));
        $this->assertSame('.well-known/index.html', OutputWriter::fileForPath('/.well-known'));
    }

    public function testCreatesTheDirectoryAndLeavesAMarker()
    {
        $writer = new OutputWriter(new Filesystem(), $this->root . '/out/dist', $this->root);
        $writer->prepare();
        $writer->write('about/index.html', 'about');

        $this->assertFileExists($this->root . '/out/dist/' . OutputWriter::MARKER_FILE);
        $this->assertSame('about', file_get_contents($this->root . '/out/dist/about/index.html'));
    }

    public function testEmptiesADirectoryItCreatedBefore()
    {
        $writer = new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root);
        $writer->prepare();
        $writer->write('old.html', 'old');

        $writer->prepare();

        $this->assertFileDoesNotExist($this->root . '/dist/old.html');
        $this->assertFileExists($this->root . '/dist/' . OutputWriter::MARKER_FILE);
    }

    public function testUsesAnEmptyExistingDirectory()
    {
        mkdir($this->root . '/dist');

        (new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root))->prepare();

        $this->assertFileExists($this->root . '/dist/' . OutputWriter::MARKER_FILE);
    }

    public function testRefusesANonEmptyDirectoryWithoutMarker()
    {
        mkdir($this->root . '/dist');
        file_put_contents($this->root . '/dist/important.txt', 'keep me');

        try {
            (new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root))->prepare();
            $this->fail('Expected an ExportException.');
        } catch (ExportException $e) {
            $this->assertStringContainsString('not empty', $e->getMessage());
        }

        $this->assertFileExists($this->root . '/dist/important.txt');
    }

    public function testRefusesDirectoriesOutsideTheProjectRoot()
    {
        $cases = [$this->root . '/../elsewhere', $this->root, $this->root . '/dist/../..', '/tmp'];

        foreach ($cases as $dir) {
            try {
                (new OutputWriter(new Filesystem(), $dir, $this->root))->assertSafe();
                $this->fail("Expected an ExportException for {$dir}.");
            } catch (ExportException $e) {
                $this->assertStringContainsString('must be inside the project root', $e->getMessage());
            }
        }
    }

    public function testRefusesAFile()
    {
        file_put_contents($this->root . '/dist', 'a file');

        $this->expectException(ExportException::class);

        (new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root))->assertSafe();
    }

    public function testAcceptsAMissingOutputDirectoryUnderASymlinkedProjectRoot()
    {
        // Like /tmp -> /private/tmp on macOS: the project root is given through a symbolic link, and
        // neither the output directory nor its parent exists yet.
        mkdir($this->root . '/real');
        symlink($this->root . '/real', $this->root . '/link');
        $writer = new OutputWriter(new Filesystem(), $this->root . '/link/.mockkit/dist', $this->root . '/link');

        $writer->assertSafe();
        $writer->prepare();

        $this->assertSame(realpath($this->root) . '/real/.mockkit/dist', $writer->outputDir());
        $this->assertFileExists($this->root . '/real/.mockkit/dist/' . OutputWriter::MARKER_FILE);
    }

    public function testRefusesPathsThatLeaveTheOutputDirectory()
    {
        $writer = new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root);
        $writer->prepare();

        foreach (['../escape.txt', 'a/../../escape.txt', 'a/./b.txt', '..\\escape.txt'] as $path) {
            try {
                $writer->write($path, 'x');
                $this->fail("{$path} was written");
            } catch (ExportException $e) {
                $this->assertStringContainsString('must stay inside the output directory', $e->getMessage());
            }
        }
        $this->assertFileDoesNotExist($this->root . '/escape.txt');

        $writer->write('.well-known/security.txt', 'ok');
        $this->assertFileExists($this->root . '/dist/.well-known/security.txt');
    }
}
