<?php

namespace MockKit\Laravel\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use MockKit\Laravel\Tests\Fixtures\StateCallbacks;
use MockKit\Laravel\Tests\Fixtures\User;
use MockKit\Laravel\Tests\TestCase;

class StateVariationTest extends TestCase
{
    /**
     * @return array{0: int, 1: string}
     */
    private function export(array $parameters = []): array
    {
        $exitCode = Artisan::call('mockkit:export', $parameters);

        return [$exitCode, Artisan::output()];
    }

    private function setStates(array $states)
    {
        $this->app['config']->set('mockkit.states', $states);
    }

    /**
     * VerifyCsrfToken lets every request through while running unit tests (the "testing"
     * environment), so switch to another environment to check that submits pass it for real.
     */
    private function enableCsrfVerification()
    {
        $this->app['env'] = 'local';
    }

    public function testInjectsErrorsOldInputAndFlashDataIntoTheSession()
    {
        $this->writeManifest(['/register/__state/validation-error/', '/register']);
        $this->setStates(['/register' => ['validation-error' => ['session' => [
            'errors' => ['email' => 'The email is invalid.', 'name' => ['The name is required.', 'Second message.']],
            'error_bags' => ['login' => ['code' => 'The code is wrong.']],
            'old' => ['email' => 'not-an-email'],
            'flash' => ['status' => 'Please fix the errors.'],
        ]]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('200  /register/__state/validation-error -> register/__state/validation-error/index.html', $output);

        $state = $this->readOutput('register/__state/validation-error/index.html');
        $this->assertStringContainsString('<p class="error" id="error-email">The email is invalid.</p>', $state);
        $this->assertStringContainsString('<p class="error" id="error-name">The name is required.</p>', $state);
        $this->assertStringContainsString('<p class="error" id="error-login-code">The code is wrong.</p>', $state);
        $this->assertStringContainsString('<input name="email" value="not-an-email">', $state);
        $this->assertStringContainsString('<p id="status">Please fix the errors.</p>', $state);

        $plain = $this->readOutput('register/index.html');
        $this->assertStringNotContainsString('class="error"', $plain);
        $this->assertStringNotContainsString('not-an-email', $plain);
        $this->assertStringNotContainsString('id="status"', $plain);
    }

    public function testALoginDuringASubmitDoesNotLeakIntoLaterPages()
    {
        $this->writeManifest(['/login/__state/logged-in', '/']);
        $this->setStates(['/login' => ['logged-in' => ['submit' => ['data' => ['email' => 'bob@example.com']]]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('<span id="whoami">Bob</span>', $this->readOutput('login/__state/logged-in/index.html'));
        $this->assertStringContainsString('<span id="whoami"> guest </span>', $this->readOutput('index.html'));
    }

    public function testDoesNotSendCookiesThatTheApplicationDeleted()
    {
        $this->writeManifest(['/cookies/__state/forgotten']);
        $this->setStates(['/cookies' => ['forgotten' => ['submit' => ['from' => false]]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('<p id="tracker">not sent</p>', $this->readOutput('cookies/__state/forgotten/index.html'));
    }

    public function testKeepsTheMethodAndBodyOn307And308Redirects()
    {
        $this->writeManifest(['/moved/__state/temporary', '/moved/__state/permanent', '/moved/__state/found']);
        $states = [];
        foreach (['temporary' => 307, 'permanent' => 308, 'found' => 302] as $name => $status) {
            $states[$name] = ['submit' => ['from' => false, 'data' => ['name' => 'Ann', 'status' => $status]]];
        }
        $this->setStates(['/moved' => $states]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('<p id="moved">POST Ann</p>', $this->readOutput('moved/__state/temporary/index.html'));
        $this->assertStringContainsString('<p id="moved">POST Ann</p>', $this->readOutput('moved/__state/permanent/index.html'));
        $this->assertStringContainsString('<p id="moved">GET </p>', $this->readOutput('moved/__state/found/index.html'));
    }

    public function testInjectsErrorsWithJsonSessionSerialization()
    {
        // The default since Laravel 13. Older versions ignore the setting.
        $this->app['config']->set('session.serialization', 'json');
        $this->writeManifest(['/register/__state/validation-error']);
        $this->setStates(['/register' => ['validation-error' => ['session' => [
            'errors' => ['email' => 'The email is invalid.'],
            'old' => ['email' => 'not-an-email'],
        ]]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $state = $this->readOutput('register/__state/validation-error/index.html');
        $this->assertStringContainsString('<p class="error" id="error-email">The email is invalid.</p>', $state);
        $this->assertStringContainsString('<input name="email" value="not-an-email">', $state);
    }

    public function testSubmitsTheFormAndRendersTheValidationErrors()
    {
        $this->enableCsrfVerification();
        $this->writeManifest(['/register/__state/invalid', '/register']);
        $this->setStates(['/register' => ['invalid' => ['submit' => [
            'data' => ['name' => 'Taro', 'email' => 'not-an-email'],
        ]]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $state = $this->readOutput('register/__state/invalid/index.html');
        $this->assertStringContainsString('id="error-email"', $state);
        $this->assertStringNotContainsString('id="error-name"', $state);
        $this->assertStringContainsString('<input name="name" value="Taro">', $state);
        $this->assertStringNotContainsString('id="error-email"', $this->readOutput('register/index.html'));
    }

    public function testSubmitsTheFormFollowsTheRedirectAndRollsBackTheWrite()
    {
        $this->enableCsrfVerification();
        $this->writeManifest(['/register/__state/submitted', '/about']);
        $this->setStates(['/register' => ['submitted' => ['submit' => [
            'method' => 'post',
            'uri' => '/register',
            'data' => ['name' => 'Taro', 'email' => 'taro@example.com'],
        ]]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $state = $this->readOutput('register/__state/submitted/index.html');
        $this->assertStringContainsString('<h1>About</h1>', $state);
        $this->assertStringContainsString('<p id="status">Welcome, Taro!</p>', $state);
        $this->assertStringNotContainsString('id="status"', $this->readOutput('about/index.html'));
        $this->assertSame(3, User::query()->count());
    }

    public function testCanKeepTheRedirectOfASubmit()
    {
        $this->enableCsrfVerification();
        $this->writeManifest(['/register/__state/redirect']);
        $this->setStates(['/register' => ['redirect' => ['submit' => [
            'data' => ['name' => 'Taro', 'email' => 'taro@example.com'],
            'follow' => false,
        ]]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('302  /register/__state/redirect', $output);
        $this->assertStringContainsString('content="0; url=/register/done"', $this->readOutput('register/__state/redirect/index.html'));
    }

    public function testFailsASubmitWithoutTheCsrfToken()
    {
        $this->enableCsrfVerification();
        $this->writeManifest(['/register/__state/no-token']);
        $this->setStates(['/register' => ['no-token' => ['submit' => [
            'data' => ['name' => 'Taro', 'email' => 'taro@example.com'],
            'from' => false,
        ]]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('Error: /register/__state/no-token: The page responded with HTTP 419.', $output);
    }

    public function testAddsQueryParameters()
    {
        $this->writeManifest(['/search/__state/results', '/__state/home-query']);
        $this->setStates([
            '/search' => ['results' => ['query' => ['q' => 'laravel']]],
            '/' => ['home-query' => ['query' => ['q' => 'x']]],
        ]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('<p id="query">q=laravel</p>', $this->readOutput('search/__state/results/index.html'));
        $this->assertFileExists($this->outputPath('__state/home-query/index.html'));
    }

    public function testRunsCallbacks()
    {
        $this->writeManifest(['/search/__state/compact', '/search/__state/replaced', '/search/__state/invalid']);
        $this->setStates(['/search' => [
            'compact' => ['callback' => [StateCallbacks::class, 'compactMode']],
            'replaced' => ['callback' => StateCallbacks::class . '@replaceRequest'],
            'invalid' => ['callback' => [StateCallbacks::class, 'invalidReturn']],
        ]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('<p id="mode">mode=compact</p>', $this->readOutput('search/__state/compact/index.html'));
        $this->assertStringContainsString('<p id="query">q=replaced</p>', $this->readOutput('search/__state/replaced/index.html'));
        $this->assertStringContainsString('Error: /search/__state/invalid: The state callback must return nothing or a request, but returned integer.', $output);
    }

    public function testOverridesTheUserPerState()
    {
        $this->writeManifest(['/about', '/about/__state/as-bob']);
        $this->app['config']->set('mockkit.pages', ['/about' => ['auth' => ['user' => 1]]]);
        $this->setStates(['/about' => ['as-bob' => [
            'auth' => ['user' => 2],
            'session' => ['flash' => ['status' => 'Hi Bob']],
        ]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('<span id="whoami">Alice</span>', $this->readOutput('about/index.html'));
        $this->assertStringContainsString('<span id="whoami">Bob</span>', $this->readOutput('about/__state/as-bob/index.html'));
    }

    public function testReportsStatesThatAreNotDefined()
    {
        $this->writeManifest(['/about', '/about/__state/missing']);

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('---  /about/__state/missing -> (not written)', $output);
        $this->assertStringContainsString('Error: /about/__state/missing: The state "missing" is not defined. Add it to the "states" config under "/about".', $output);
        $this->assertFileExists($this->outputPath('about/index.html'));
    }

    public function testReportsInvalidStates()
    {
        $this->writeManifest(['/about/__state/typo', '/about/__state/empty']);
        $this->setStates(['/about' => [
            'typo' => ['sesion' => []],
            'empty' => [],
        ]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('Invalid state "typo" of /about: Unknown key "sesion" in the state.', $output);
        $this->assertStringContainsString('Invalid state "empty" of /about: The state has nothing to apply.', $output);
    }

    public function testExportsStatesThatAreNotInTheSitemapWithAWarning()
    {
        $this->writeManifest(['/search']);
        $this->setStates(['/search' => ['results' => ['query' => ['q' => 'laravel']]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('Warning: /search/__state/results: The state is not in the sitemap of mockkit.json', $output);
        $this->assertFileExists($this->outputPath('search/__state/results/index.html'));

        list($exitCode, $output) = $this->export(['--strict' => true]);
        $this->assertSame(1, $exitCode, $output);
    }

    public function testListsStatesInADryRunAndHonoursThePathOption()
    {
        $this->writeManifest(['/search', '/search/__state/results']);
        $this->setStates(['/search' => [
            'results' => ['query' => ['q' => 'laravel']],
            'other' => ['query' => ['q' => 'other']],
        ]]);

        list($exitCode, $output) = $this->export(['--dry-run' => true]);

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('plan /search/__state/results -> search/__state/results/index.html', $output);
        $this->assertStringContainsString('plan /search/__state/other -> search/__state/other/index.html', $output);

        list($exitCode, $output) = $this->export(['--path' => ['/search/__state/results/']]);

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('/search/__state/results', $output);
        $this->assertStringNotContainsString('/search/__state/other', $output);
        $this->assertStringNotContainsString(' /search ->', $output);
    }

    public function testRejectsStateNamesThatAreNotASingleSegment()
    {
        $this->writeManifest(['/search']);
        $this->setStates(['/search' => ['a/b' => ['query' => ['q' => 'x']]]]);

        list($exitCode, $output) = $this->export();

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('"a/b" cannot be used as a state name of /search', $output);
    }
}
