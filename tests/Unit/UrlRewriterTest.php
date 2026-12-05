<?php

namespace MockKit\Laravel\Tests\Unit;

use MockKit\Laravel\Export\ExportException;
use MockKit\Laravel\Export\UrlRewriter;
use PHPUnit\Framework\TestCase;

class UrlRewriterTest extends TestCase
{
    public function testMakesUrlsRootRelative()
    {
        $rewriter = new UrlRewriter('http://mockkit.localhost');

        $cases = [
            '<a href="http://mockkit.localhost/about">' => '<a href="/about">',
            '<a href="https://mockkit.localhost/about">' => '<a href="/about">',
            '<img src="//mockkit.localhost/img/a.png">' => '<img src="/img/a.png">',
            '<a href="http://mockkit.localhost">' => '<a href="/">',
            '<a href="http://mockkit.localhost/">' => '<a href="/">',
            '<a href="http://mockkit.localhost?page=2">' => '<a href="/?page=2">',
            '{"url":"http:\/\/mockkit.localhost\/about"}' => '{"url":"\/about"}',
            '{"url":"http:\/\/mockkit.localhost"}' => '{"url":"\/"}',
            'url(http://mockkit.localhost/build/a.woff2)' => 'url(/build/a.woff2)',
            '<a href="http://MOCKKIT.localhost/x">' => '<a href="/x">',
        ];

        foreach ($cases as $input => $expected) {
            $this->assertSame($expected, $rewriter->rewrite($input), $input);
        }
    }

    public function testLeavesOtherHostsAlone()
    {
        $rewriter = new UrlRewriter('http://mockkit.localhost');

        $untouched = [
            '<a href="https://example.com/about">',
            '<a href="http://mockkit.localhost.example.com/about">',
            '<a href="http://mockkit.localhost:8080/about">',
            '<a href="http://sub.mockkit.localhost/about">',
        ];

        foreach ($untouched as $input) {
            $this->assertSame($input, $rewriter->rewrite($input), $input);
        }
    }

    public function testSupportsARenderUrlWithAPort()
    {
        $rewriter = new UrlRewriter('http://127.0.0.1:9999');

        $this->assertSame('<a href="/about">', $rewriter->rewrite('<a href="http://127.0.0.1:9999/about">'));
        $this->assertSame('<a href="http://127.0.0.1/about">', $rewriter->rewrite('<a href="http://127.0.0.1/about">'));
    }

    public function testRejectsARenderUrlWithoutHost()
    {
        $this->expectException(ExportException::class);

        new UrlRewriter('not a url');
    }
}
