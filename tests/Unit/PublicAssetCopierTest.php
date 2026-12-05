<?php

namespace MockKit\Laravel\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use MockKit\Laravel\Export\OutputWriter;
use MockKit\Laravel\Export\PublicAssetCopier;
use PHPUnit\Framework\TestCase;

class PublicAssetCopierTest extends TestCase
{
    /** @var string */
    private $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/mockkit-copier-' . bin2hex(random_bytes(6));
        $files = [
            'public/index.php' => '<?php',
            'public/.htaccess' => 'x',
            'public/hot' => 'http://localhost:5173',
            'public/robots.txt' => 'User-agent: *',
            'public/build/manifest.json' => '{}',
            'public/build/assets/app.js' => 'app',
            'public/private/secret.txt' => 'secret',
            'storage-target/avatar.png' => 'png',
        ];
        foreach ($files as $path => $contents) {
            @mkdir(dirname($this->root . '/' . $path), 0777, true);
            file_put_contents($this->root . '/' . $path, $contents);
        }
        symlink($this->root . '/storage-target', $this->root . '/public/storage');
        symlink($this->root . '/storage-target/avatar.png', $this->root . '/public/linked.txt');
    }

    protected function tearDown(): void
    {
        @unlink($this->root . '/public/storage');
        @unlink($this->root . '/public/linked.txt');
        @unlink($this->root . '/storage-target/loop');
        @unlink($this->root . '/public/images');
        (new Filesystem())->deleteDirectory($this->root);
    }

    public function testCopiesPublicFilesExceptExcludedOnesAndSkipsLinkedDirectories()
    {
        $writer = new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root);
        $writer->prepare();
        $copier = new PublicAssetCopier();

        $count = $copier->copy($this->root . '/public', $writer, ['index.php', '.htaccess', 'hot', 'private/*']);

        $this->assertSame(4, $count);
        $this->assertFileExists($this->root . '/dist/robots.txt');
        $this->assertFileExists($this->root . '/dist/build/manifest.json');
        $this->assertFileExists($this->root . '/dist/build/assets/app.js');
        $this->assertFileExists($this->root . '/dist/linked.txt');
        $this->assertFalse(is_link($this->root . '/dist/linked.txt'));
        $this->assertFileDoesNotExist($this->root . '/dist/storage');
        $this->assertSame(['storage'], $copier->skippedLinks());
        $this->assertFileDoesNotExist($this->root . '/dist/index.php');
        $this->assertFileDoesNotExist($this->root . '/dist/.htaccess');
        $this->assertFileDoesNotExist($this->root . '/dist/hot');
        $this->assertFileDoesNotExist($this->root . '/dist/private/secret.txt');
    }

    public function testDoesNotReportAnExcludedLinkedDirectory()
    {
        $writer = new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root);
        $writer->prepare();
        $copier = new PublicAssetCopier();

        $copier->copy($this->root . '/public', $writer, ['storage/*']);

        $this->assertSame([], $copier->skippedLinks());
    }

    public function testFollowsLinkedDirectoriesWhenAskedAndStopsAtLoops()
    {
        symlink($this->root . '/public', $this->root . '/storage-target/loop');
        $writer = new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root);
        $writer->prepare();
        $copier = new PublicAssetCopier();

        $count = $copier->copy($this->root . '/public', $writer, ['index.php', '.htaccess', 'hot', 'private/*'], true);

        $this->assertSame(5, $count);
        $this->assertFileExists($this->root . '/dist/storage/avatar.png');
        $this->assertFalse(is_link($this->root . '/dist/storage'));
        $this->assertFileDoesNotExist($this->root . '/dist/storage/loop');
        $this->assertSame([], $copier->skippedLinks());
    }

    public function testCopiesEveryLinkToTheSameDirectory()
    {
        symlink($this->root . '/storage-target', $this->root . '/public/images');
        $writer = new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root);
        $writer->prepare();

        (new PublicAssetCopier())->copy($this->root . '/public', $writer, [], true);

        $this->assertFileExists($this->root . '/dist/storage/avatar.png');
        $this->assertFileExists($this->root . '/dist/images/avatar.png');
    }

    public function testIgnoresAMissingPublicDirectory()
    {
        $writer = new OutputWriter(new Filesystem(), $this->root . '/dist', $this->root);
        $writer->prepare();

        $this->assertSame(0, (new PublicAssetCopier())->copy($this->root . '/missing', $writer, []));
    }
}
