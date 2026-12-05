<?php

namespace MockKit\Laravel\Export;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use MockKit\Laravel\Manifest\Manifest;
use MockKit\Laravel\Manifest\ManifestReader;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Exports the pages listed in mockkit.json as static files.
 */
class Exporter
{
    const DEFAULT_RENDER_URL = 'http://mockkit.localhost';

    /** @var Application */
    private $app;

    /** @var Filesystem */
    private $files;

    public function __construct(Application $app, Filesystem $files)
    {
        $this->app = $app;
        $this->files = $files;
    }

    /**
     * @param array $config  The "mockkit" config.
     * @param array $options only (string[]): restrict to these paths; output (string|null): override the
     *                       output directory; dry_run (bool): only list what would be written;
     *                       strict (bool): treat warnings as errors.
     * @throws ExportException|\MockKit\Laravel\Manifest\ManifestException when the export cannot start.
     */
    public function export(array $config, array $options = []): ExportResult
    {
        $result = new ExportResult();

        $manifestPath = isset($config['manifest']) ? (string) $config['manifest'] : $this->app->basePath('mockkit.json');
        $manifest = (new ManifestReader())->read($manifestPath);

        $collector = new TargetCollector();
        $states = new StateRegistry(isset($config['states']) ? $config['states'] : null, $collector);
        $targets = $collector->collect(
            $manifest,
            array_merge(isset($config['paths']) ? (array) $config['paths'] : [], $states->paths()),
            isset($config['exclude']) ? (array) $config['exclude'] : [],
            isset($options['only']) ? (array) $options['only'] : []
        );
        $sitemapPaths = array_map([$collector, 'normalize'], $manifest->pagePaths());
        if ($targets === []) {
            $result->addWarning(null, 'There are no pages to export. Add pages to the "sitemap" in mockkit.json.');
        }

        $writer = new OutputWriter($this->files, $this->resolveOutputDir($config, $options, $manifest), $manifest->projectRoot());
        $result->setOutputDir($writer->outputDir());

        $publicPath = isset($config['public']['path']) && $config['public']['path'] ? (string) $config['public']['path'] : $this->app->make('path.public');
        $this->preflight($publicPath, $result);

        if (! empty($options['dry_run'])) {
            $writer->assertSafe();
            foreach ($targets as $target) {
                if ($this->resolveState($target, $states, $sitemapPaths, $result) === false) {
                    continue;
                }
                $result->addPage($target->path(), OutputWriter::fileForPath($target->path()), null);
            }

            return $this->finish($result, $options);
        }

        $writer->prepare();
        $copier = new PublicAssetCopier();
        $result->setCopiedFiles($copier->copy(
            $publicPath,
            $writer,
            isset($config['public']['exclude']) ? (array) $config['public']['exclude'] : [],
            ! empty($config['public']['follow_symlinks'])
        ));
        foreach ($copier->skippedLinks() as $link) {
            $result->addWarning(null, sprintf(
                'public/%s is a symbolic link to a directory and was not copied. Set "public.follow_symlinks" '
                . 'to true to copy linked directories, or add "%s" to "public.exclude" to hide this warning.',
                $link,
                $link
            ));
        }

        $renderUrl = ! empty($config['render_url']) ? (string) $config['render_url'] : self::DEFAULT_RENDER_URL;
        $rewriter = new UrlRewriter($renderUrl);
        $leftoverPattern = $this->leftoverPattern((string) $this->app['config']->get('app.url'), $renderUrl);

        $renderer = new Renderer($this->app, $renderUrl);
        $renderer->prepare();
        $auth = new AuthApplier($this->app, $config);
        $guard = new SideEffectGuard($this->app, $config);

        try {
            $guard->begin($result);
            foreach ($targets as $target) {
                $state = $this->resolveState($target, $states, $sitemapPaths, $result);
                if ($state === false) {
                    continue;
                }
                try {
                    $auth->apply($target, $state);
                    $response = $renderer->render($target->basePath(), $state);
                    $this->writeResponse($target, $response, $writer, $rewriter, $leftoverPattern, $result);
                } catch (Throwable $e) {
                    $result->addError($target->path(), $e->getMessage());
                } finally {
                    $auth->reset();
                    $renderer->resetSession();
                }
            }
        } finally {
            $guard->end();
        }

        return $this->finish($result, $options);
    }

    private function finish(ExportResult $result, array $options): ExportResult
    {
        if (! empty($options['strict'])) {
            $result->promoteWarnings();
        }

        return $result;
    }

    /**
     * The --output option, then the "output" config, then "build.distDir" of mockkit.json.
     * Relative paths are resolved from the project root.
     */
    private function resolveOutputDir(array $config, array $options, Manifest $manifest): string
    {
        if (! empty($options['output'])) {
            $dir = (string) $options['output'];
        } elseif (! empty($config['output'])) {
            $dir = (string) $config['output'];
        } else {
            $dir = $manifest->distDir();
        }

        return strpos($dir, '/') === 0 ? $dir : $manifest->projectRoot() . '/' . $dir;
    }

    private function preflight(string $publicPath, ExportResult $result)
    {
        if (is_file($publicPath . '/hot')) {
            throw new ExportException(
                "{$publicPath}/hot exists, so the pages would load assets from the Vite or Mix dev server. "
                . 'Stop the dev server and run `npm run build` before exporting.'
            );
        }

        $usesBundler = false;
        foreach (['vite.config.js', 'vite.config.ts', 'vite.config.mjs', 'webpack.mix.js'] as $file) {
            if (is_file($this->app->basePath($file))) {
                $usesBundler = true;
                break;
            }
        }
        if ($usesBundler && ! is_file($publicPath . '/build/manifest.json') && ! is_file($publicPath . '/mix-manifest.json')) {
            $result->addWarning(null, 'No built assets were found (public/build/manifest.json or public/mix-manifest.json). Run `npm run build` first.');
        }

        if (class_exists('Livewire\Livewire') || class_exists('Livewire\LivewireManager')) {
            $result->addWarning(null, 'Livewire is installed. Livewire components need a server and will not work in the exported pages.');
        }
        if (class_exists('Inertia\Inertia')) {
            $result->addWarning(null, 'Inertia is installed. Navigation between Inertia pages needs a server and will not work in the exported pages.');
        }
    }

    /**
     * The state of a state variation target, null for a plain page, or false (after recording the
     * error) when the state is not configured or invalid.
     *
     * @param string[] $sitemapPaths
     * @return StateSpec|null|false
     */
    private function resolveState(Target $target, StateRegistry $states, array $sitemapPaths, ExportResult $result)
    {
        if ($target->state() === null) {
            return null;
        }

        try {
            $state = $states->find($target);
        } catch (ExportException $e) {
            $result->addPage($target->path(), null, null);
            $result->addError($target->path(), $e->getMessage());

            return false;
        }

        if (! in_array($target->path(), $sitemapPaths, true)) {
            $result->addWarning($target->path(), 'The state is not in the sitemap of mockkit.json, so it will not be listed in MockKit. Add it as a page with this path.');
        }

        return $state;
    }

    private function writeResponse(Target $target, Response $response, OutputWriter $writer, UrlRewriter $rewriter, ?string $leftoverPattern, ExportResult $result)
    {
        $status = $response->getStatusCode();
        $file = OutputWriter::fileForPath($target->path());

        if ($response->isRedirection()) {
            $location = $rewriter->rewrite((string) $response->headers->get('Location'));
            $writer->write($file, $this->redirectPage($location));
            $result->addPage($target->path(), $file, $status);

            return;
        }

        if ($status < 200 || $status >= 300) {
            $result->addPage($target->path(), null, $status);
            $result->addError($target->path(), "The page responded with HTTP {$status}.");

            return;
        }

        $body = ResponseBody::of($response);
        if (ResponseBody::isText($response)) {
            $body = $rewriter->rewrite($body);
            if ($leftoverPattern !== null && preg_match_all($leftoverPattern, $body) > 0) {
                $result->addWarning($target->path(), 'The page still contains absolute URLs with APP_URL. Make sure they are generated with url(), route() or asset() at request time.');
            }
        }

        if (! OutputWriter::hasExtension(trim($target->path(), '/')) && ! ResponseBody::isHtml($response)) {
            $result->addWarning($target->path(), sprintf(
                'The page responded with "%s" but is saved as %s. Give the path a file extension to keep its type.',
                $response->headers->get('Content-Type'),
                $file
            ));
        }

        $writer->write($file, $body);
        $result->addPage($target->path(), $file, $status);
    }

    private function redirectPage(string $location): string
    {
        $escaped = htmlspecialchars($location, ENT_QUOTES, 'UTF-8');

        return "<!doctype html>\n<html>\n<head>\n<meta charset=\"utf-8\">\n"
            . "<meta http-equiv=\"refresh\" content=\"0; url={$escaped}\">\n"
            . "<title>Redirecting to {$escaped}</title>\n</head>\n"
            . "<body><a href=\"{$escaped}\">{$escaped}</a></body>\n</html>\n";
    }

    /**
     * A pattern that finds absolute URLs on the original APP_URL host, or null when there is nothing
     * meaningful to look for.
     */
    private function leftoverPattern(string $appUrl, string $renderUrl): ?string
    {
        $host = parse_url($appUrl, PHP_URL_HOST);
        if (! is_string($host) || $host === '' || $host === parse_url($renderUrl, PHP_URL_HOST)) {
            return null;
        }
        $port = parse_url($appUrl, PHP_URL_PORT);

        return '~(?:\\\\?/){2}' . preg_quote($host . ($port ? ':' . $port : ''), '~') . '(?![\w.:-])~i';
    }
}
