<?php

namespace MockKit\Laravel\Tests\Feature;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use MockKit\Laravel\Http\Middleware\UseViewerOrigin;
use MockKit\Laravel\Tests\TestCase;

class ViewerOriginTest extends TestCase
{
    const VIEWER = 'http://localhost:8787';

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        // The middleware only acts in the local environment.
        $app['env'] = 'local';
    }

    public function testIsRegisteredAsGlobalMiddlewareInTheLocalEnvironment()
    {
        $this->assertTrue($this->app->make(HttpKernel::class)->hasMiddleware(UseViewerOrigin::class));
    }

    public function testBuildsUrlsForTheViewer()
    {
        $html = $this->get('/', [UseViewerOrigin::HEADER => self::VIEWER])->getContent();

        $this->assertStringContainsString('<a id="about-link" href="http://localhost:8787/about">', $html);
        $this->assertStringContainsString('href="http://localhost:8787/css/app.css"', $html);
        $this->assertStringNotContainsString('http://localhost/', $html);
    }

    public function testRedirectsInsideTheViewer()
    {
        $this->get('/go', [UseViewerOrigin::HEADER => self::VIEWER])
            ->assertRedirect('http://localhost:8787/about');
    }

    public function testMovesTheRefererToTheViewerForRedirectBack()
    {
        $this->get('/back', [
            UseViewerOrigin::HEADER => self::VIEWER,
            'Referer' => 'http://localhost/register?step=2',
        ])->assertRedirect('http://localhost:8787/register?step=2');

        // A referer on another host is left alone.
        $this->get('/back', [
            UseViewerOrigin::HEADER => self::VIEWER,
            'Referer' => 'http://localhost.example.com/page',
        ])->assertRedirect('http://localhost.example.com/page');
    }

    public function testSupportsHttpsAndDefaultPorts()
    {
        $this->app['config']->set('mockkit.dev.allowed_hosts', ['viewer.test']);

        $this->get('/request-info', [UseViewerOrigin::HEADER => 'https://viewer.test'])
            ->assertJson([
                'url' => 'https://viewer.test/request-info',
                'secure' => true,
                'route' => 'https://viewer.test/about',
            ]);
    }

    public function testIgnoresViewerHostsThatAreNotAllowed()
    {
        // Anyone who reaches the application could send the header and point links (e.g. password
        // reset links) to their own host.
        $this->get('/request-info', [UseViewerOrigin::HEADER => 'http://evil.test'])
            ->assertJson(['route' => 'http://localhost/about', 'secure' => false]);

        $this->app['config']->set('mockkit.dev.allowed_hosts', ['*.example.test']);

        $this->get('/request-info', [UseViewerOrigin::HEADER => 'http://evil.test'])
            ->assertJson(['route' => 'http://localhost/about']);
        $this->get('/request-info', [UseViewerOrigin::HEADER => 'http://viewer.example.test:8787'])
            ->assertJson(['route' => 'http://viewer.example.test:8787/about']);
    }

    public function testIgnoresRequestsWithoutAValidHeader()
    {
        foreach ([null, '', 'javascript:alert(1)', 'http://localhost:8787/path', 'http://user@localhost:8787', 'ftp://localhost', "http://a\nb"] as $value) {
            $headers = $value === null ? [] : [UseViewerOrigin::HEADER => $value];
            $this->get('/request-info', $headers)
                ->assertJson(['route' => 'http://localhost/about']);
        }
    }

    public function testCanBeTurnedOff()
    {
        $this->app['config']->set('mockkit.dev.viewer_origin', false);

        $this->get('/request-info', [UseViewerOrigin::HEADER => self::VIEWER])
            ->assertJson(['route' => 'http://localhost/about']);
    }

    public function testDoesNothingOutsideTheLocalEnvironment()
    {
        $this->app['env'] = 'production';

        $this->get('/request-info', [UseViewerOrigin::HEADER => self::VIEWER])
            ->assertJson(['route' => 'http://localhost/about']);
    }
}
