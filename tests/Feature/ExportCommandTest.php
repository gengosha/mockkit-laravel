<?php

namespace MockKit\Laravel\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use MockKit\Laravel\Export\OutputWriter;
use MockKit\Laravel\Tests\Fixtures\DemoUsers;
use MockKit\Laravel\Tests\Fixtures\FailingSeeder;
use MockKit\Laravel\Tests\Fixtures\User;
use MockKit\Laravel\Tests\TestCase;

class ExportCommandTest extends TestCase
{
    /**
     * @return array{0: int, 1: string}
     */
    private function export(array $parameters = []): array
    {
        $exitCode = Artisan::call('mockkit:export', $parameters);

        return [$exitCode, Artisan::output()];
    }

    public function testExportsSitemapPagesWithRootRelativeUrls()
    {
        $this->writeManifest(['/', '/about', '/feed.xml', '/notes.txt']);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('200  / -> index.html', $output);
        $this->assertStringContainsString('200  /about -> about/index.html', $output);

        $home = $this->readOutput('index.html');
        $this->assertStringContainsString('<a id="home-link" href="/">', $home);
        $this->assertStringContainsString('<a id="about-link" href="/about">', $home);
        $this->assertStringContainsString('<a id="mypage-link" href="/mypage">', $home);
        $this->assertStringContainsString('href="/css/app.css"', $home);
        $this->assertStringContainsString('"about":"\/about"', $home);
        $this->assertStringNotContainsString('mockkit.localhost', $home);
        $this->assertStringNotContainsString('real-app.example.com', $home);

        $this->assertStringContainsString('<mk-note>About page</mk-note>', $this->readOutput('about/index.html'));
        $this->assertSame('<feed><link href="/about"/></feed>', $this->readOutput('feed.xml'));
        $this->assertSame('streamed /about', $this->readOutput('notes.txt'));
    }

    public function testCopiesPublicFilesAndLeavesTheMarker()
    {
        $this->writeManifest(['/']);
        file_put_contents($this->projectRoot . '/public/index.php', '<?php');
        file_put_contents($this->projectRoot . '/public/mockkit-manifest.json', '{}');

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertSame('body { color: red; }', $this->readOutput('css/app.css'));
        $this->assertFileExists($this->outputPath('mockkit-manifest.json'));
        $this->assertFileExists($this->outputPath(OutputWriter::MARKER_FILE));
        $this->assertFileDoesNotExist($this->outputPath('index.php'));
        $this->assertStringContainsString('2 public file(s)', $output);
    }

    public function testRefusesToWriteOutsideTheOutputDirectory()
    {
        // A catch-all route answers any path, so the page renders; writing it must still be refused.
        $this->app['router']->fallback(function () { return 'caught'; });
        $this->writeManifest(['/../../important.txt', '/']);
        file_put_contents($this->projectRoot . '/important.txt', 'keep me');

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('cannot be written: it must stay inside the output directory', $output);
        $this->assertSame('keep me', file_get_contents($this->projectRoot . '/important.txt'));
        $this->assertFileExists($this->outputPath('index.html'));
    }

    public function testSkipsTheStorageLinkWithAWarning()
    {
        $this->writeManifest(['/']);
        mkdir($this->projectRoot . '/uploads');
        file_put_contents($this->projectRoot . '/uploads/avatar.png', 'png');
        symlink($this->projectRoot . '/uploads', $this->projectRoot . '/public/storage');

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertFileDoesNotExist($this->outputPath('storage/avatar.png'));
        $this->assertStringContainsString('public/storage is a symbolic link to a directory and was not copied.', $output);

        $this->app['config']->set('mockkit.public.follow_symlinks', true);
        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertSame('png', $this->readOutput('storage/avatar.png'));
        $this->assertStringNotContainsString('symbolic link', $output);
    }

    public function testLogsInPerPageAndDoesNotLeakTheUserIntoTheNextPage()
    {
        $this->writeManifest(['/mypage', '/']);
        $this->app['config']->set('mockkit.pages', ['/mypage' => ['auth' => ['user' => 2]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $mypage = $this->readOutput('mypage/index.html');
        $this->assertStringContainsString('<span id="whoami">Bob</span>', $mypage);
        $this->assertStringContainsString('<h1 id="email">bob@example.com</h1>', $mypage);
        $this->assertStringContainsString('<span id="whoami"> guest </span>', $this->readOutput('index.html'));
    }

    public function testResolvesTheUserFromCallables()
    {
        $this->writeManifest(['/mypage', '/about', '/']);
        $this->app['config']->set('mockkit.auth.user', [DemoUsers::class, 'first']);
        $this->app['config']->set('mockkit.pages', [
            '/about' => ['auth' => ['user' => DemoUsers::class . '@second']],
            '/' => ['auth' => ['user' => DemoUsers::class]],
        ]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('<span id="whoami">Alice</span>', $this->readOutput('mypage/index.html'));
        $this->assertStringContainsString('<span id="whoami">Bob</span>', $this->readOutput('about/index.html'));
        $this->assertStringContainsString('<span id="whoami">Carol</span>', $this->readOutput('index.html'));
    }

    public function testAPageCanOptOutOfTheGlobalUser()
    {
        $this->writeManifest(['/mypage']);
        $this->app['config']->set('mockkit.auth.user', 1);
        $this->app['config']->set('mockkit.pages', ['/mypage' => ['auth' => ['user' => null]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('302  /mypage -> mypage/index.html', $output);
        $this->assertStringContainsString('content="0; url=/login"', $this->readOutput('mypage/index.html'));
    }

    public function testReportsAUserThatCannotBeResolved()
    {
        $this->writeManifest(['/mypage', '/about']);
        $this->app['config']->set('mockkit.pages', ['/mypage' => ['auth' => ['user' => 999]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('/mypage: Could not resolve the user to log in as (999)', $output);
        $this->assertFileExists($this->outputPath('about/index.html'));
    }

    public function testWritesRedirectPages()
    {
        $this->writeManifest(['/go']);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $page = $this->readOutput('go/index.html');
        $this->assertStringContainsString('<meta http-equiv="refresh" content="0; url=/about">', $page);
        $this->assertStringContainsString('<a href="/about">/about</a>', $page);
    }

    public function testDoesNotLeakFlashedSessionDataIntoTheNextPage()
    {
        $this->writeManifest(['/flash', '/about']);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('Flashed on /flash', $this->readOutput('flash/index.html'));
        $this->assertStringNotContainsString('id="status"', $this->readOutput('about/index.html'));
    }

    public function testRollsBackDatabaseWritesAndFakesMail()
    {
        $this->writeManifest(['/side-effects']);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertSame(3, User::query()->count());
        $this->assertInstanceOf(MailFake::class, Mail::getFacadeRoot());
    }

    public function testReportsAFailingSeederAndRollsBackWhatItWrote()
    {
        $this->writeManifest(['/']);
        $this->app['config']->set('mockkit.database.seeders', [FailingSeeder::class]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('The seeder ' . FailingSeeder::class . ' failed: Duplicate entry', $output);
        $this->assertSame(3, User::query()->count());
        $this->assertSame(0, $this->app['db']->connection()->transactionLevel());
    }

    public function testReportsErrorPagesAndKeepsGoing()
    {
        $this->writeManifest(['/broken', '/missing', '/about']);

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('/broken: The page responded with HTTP 500.', $output);
        $this->assertStringContainsString('/missing: The page responded with HTTP 404.', $output);
        $this->assertStringContainsString('2 error(s)', $output);
        $this->assertFileDoesNotExist($this->outputPath('broken/index.html'));
        $this->assertFileExists($this->outputPath('about/index.html'));
    }

    public function testWarnsAboutNonHtmlResponsesOnExtensionlessPathsAndFailsInStrictMode()
    {
        $this->writeManifest(['/data']);

        list($exitCode, $output) = $this->export();
        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('Warning: /data: The page responded with "application/json"', $output);
        $this->assertSame('{"about":"\/about"}', $this->readOutput('data/index.html'));

        list($exitCode, $output) = $this->export(['--strict' => true]);
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Error: /data: The page responded with "application/json"', $output);
    }

    public function testExportsOnlyTheGivenPaths()
    {
        $this->writeManifest(['/', '/about']);

        list($exitCode, $output) = $this->export(['--path' => ['/about']]);

        $this->assertSame(0, $exitCode, $output);
        $this->assertFileExists($this->outputPath('about/index.html'));
        $this->assertFileDoesNotExist($this->outputPath('index.html'));
    }

    public function testDryRunWritesNothing()
    {
        $this->writeManifest(['/', '/about']);

        list($exitCode, $output) = $this->export(['--dry-run' => true]);

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('plan /about -> about/index.html', $output);
        $this->assertStringContainsString('2 page(s) would be written', $output);
        $this->assertDirectoryDoesNotExist($this->outputPath());
    }

    public function testUsesTheOutputOption()
    {
        $this->writeManifest(['/']);

        list($exitCode, $output) = $this->export(['--output' => 'custom-out']);

        $this->assertSame(0, $exitCode, $output);
        $this->assertFileExists($this->projectRoot . '/custom-out/index.html');
    }

    public function testRefusesAnUnsafeOutputDirectory()
    {
        $this->writeManifest(['/'], 'src');
        mkdir($this->projectRoot . '/src');
        file_put_contents($this->projectRoot . '/src/app.php', '<?php');

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('is not empty and was not created by mockkit:export', $output);
        $this->assertFileExists($this->projectRoot . '/src/app.php');
    }

    public function testRefusesToExportWhileTheDevServerIsRunning()
    {
        $this->writeManifest(['/']);
        file_put_contents($this->projectRoot . '/public/hot', 'http://localhost:5173');

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('npm run build', $output);
        $this->assertDirectoryDoesNotExist($this->outputPath());
    }

    public function testFailsWithoutAManifest()
    {
        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('mockkit.json was not found', $output);
    }

    public function testAppliesExtraPathsAndExclusions()
    {
        $this->writeManifest(['/', '/about']);
        $this->app['config']->set('mockkit.paths', ['/feed.xml']);
        $this->app['config']->set('mockkit.exclude', ['/abo*']);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertFileExists($this->outputPath('feed.xml'));
        $this->assertFileDoesNotExist($this->outputPath('about/index.html'));
    }
}
