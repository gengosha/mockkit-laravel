<?php

namespace MockKit\Laravel\Tests\Unit;

use MockKit\Laravel\Export\ExportException;
use MockKit\Laravel\Export\StateSpec;
use PHPUnit\Framework\TestCase;

class StateSpecTest extends TestCase
{
    public function testNormalizesSessionMessages()
    {
        $spec = StateSpec::fromConfig('/register', 'error', ['session' => [
            'errors' => ['email' => 'Invalid.', 'name' => ['Required.', 'Too short.']],
            'error_bags' => ['login' => ['code' => 'Wrong.']],
        ]]);

        $this->assertSame([
            'error_bags' => [
                'login' => ['code' => ['Wrong.']],
                'default' => ['email' => ['Invalid.'], 'name' => ['Required.', 'Too short.']],
            ],
            'old' => null,
            'flash' => [],
        ], $spec->session());
    }

    public function testFillsInSubmitDefaults()
    {
        $spec = StateSpec::fromConfig('/register', 'done', ['submit' => ['method' => 'put', 'data' => ['a' => 1]]]);

        $this->assertSame([
            'method' => 'PUT',
            'uri' => '/register',
            'data' => ['a' => 1],
            'from' => '/register',
            'follow' => true,
            'headers' => [],
        ], $spec->submit());

        $spec = StateSpec::fromConfig('/register', 'done', ['submit' => ['from' => false]]);
        $this->assertNull($spec->submit()['from']);
    }

    public function testRejectsUnknownKeys()
    {
        $this->expectException(ExportException::class);
        $this->expectExceptionMessage('Unknown key "method" in "session".');

        StateSpec::fromConfig('/register', 'error', ['session' => ['method' => 'POST']]);
    }

    public function testRejectsCallbacksThatCannotBeCalled()
    {
        $this->expectException(ExportException::class);
        $this->expectExceptionMessage('"callback" must be');

        StateSpec::fromConfig('/register', 'error', ['callback' => 'NoSuchClass@method']);
    }

    public function testRejectsAStateWithNothingToApply()
    {
        $this->expectException(ExportException::class);
        $this->expectExceptionMessage('The state has nothing to apply.');

        StateSpec::fromConfig('/register', 'error', ['auth' => ['user' => 1]]);
    }
}
