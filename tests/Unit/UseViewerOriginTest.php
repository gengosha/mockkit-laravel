<?php

namespace MockKit\Laravel\Tests\Unit;

use MockKit\Laravel\Http\Middleware\UseViewerOrigin;
use PHPUnit\Framework\TestCase;

class UseViewerOriginTest extends TestCase
{
    public function testParsesBareOrigins()
    {
        $this->assertSame(['scheme' => 'http', 'host' => 'localhost', 'port' => 8787], UseViewerOrigin::parseOrigin('http://localhost:8787'));
        $this->assertSame(['scheme' => 'https', 'host' => 'viewer.test', 'port' => null], UseViewerOrigin::parseOrigin('HTTPS://Viewer.test/'));
        $this->assertSame(['scheme' => 'http', 'host' => '[::1]', 'port' => 8787], UseViewerOrigin::parseOrigin('http://[::1]:8787'));
        $this->assertSame(['scheme' => 'http', 'host' => 'b32-abc.localhost', 'port' => 8787], UseViewerOrigin::parseOrigin('http://b32-abc.localhost:8787'));
    }

    public function testRejectsAnythingElse()
    {
        foreach ([null, 1, '', 'localhost:8787', '//localhost', 'file:///etc/passwd', 'http://localhost/x', 'http://localhost?x=1', 'http://localhost#x', 'http://u:p@localhost', "http://local host", "http://localhost\r\nX: y"] as $value) {
            $this->assertNull(UseViewerOrigin::parseOrigin($value), var_export($value, true));
        }
    }
}
