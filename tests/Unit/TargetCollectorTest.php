<?php

namespace MockKit\Laravel\Tests\Unit;

use MockKit\Laravel\Export\Target;
use MockKit\Laravel\Export\TargetCollector;
use MockKit\Laravel\Manifest\Manifest;
use PHPUnit\Framework\TestCase;

class TargetCollectorTest extends TestCase
{
    private function paths(array $targets): array
    {
        return array_map(function (Target $target) {
            return $target->path();
        }, $targets);
    }

    public function testNormalizesPaths()
    {
        $collector = new TargetCollector();

        $this->assertSame('/', $collector->normalize('/'));
        $this->assertSame('/', $collector->normalize(''));
        $this->assertSame('/about', $collector->normalize('/about/'));
        $this->assertSame('/about', $collector->normalize('about'));
        $this->assertSame('/about', $collector->normalize('/about?tab=1#top'));
        $this->assertSame('/a/b', $collector->normalize('//a//b/'));
    }

    public function testMergesSitemapAndExtraPathsWithoutDuplicates()
    {
        $manifest = new Manifest('/tmp/mockkit.json', 'x', null, ['/', '/about/', '/users/1']);

        $targets = (new TargetCollector())->collect($manifest, ['/about', '/terms'], []);

        $this->assertSame(['/', '/about', '/users/1', '/terms'], $this->paths($targets));
    }

    public function testExcludesWildcards()
    {
        $manifest = new Manifest('/tmp/mockkit.json', 'x', null, ['/', '/admin', '/admin/users', '/about']);

        $targets = (new TargetCollector())->collect($manifest, [], ['/admin*']);

        $this->assertSame(['/', '/about'], $this->paths($targets));
    }

    public function testRestrictsToTheGivenPaths()
    {
        $manifest = new Manifest('/tmp/mockkit.json', 'x', null, ['/', '/about', '/contact']);

        $targets = (new TargetCollector())->collect($manifest, [], [], ['/contact/', 'about']);

        $this->assertSame(['/about', '/contact'], $this->paths($targets));
    }

    public function testParsesStateVariationPaths()
    {
        $state = Target::fromPath('/register/__state/validation-error');
        $this->assertSame('/register', $state->basePath());
        $this->assertSame('validation-error', $state->state());

        $root = Target::fromPath('/__state/maintenance');
        $this->assertSame('/', $root->basePath());
        $this->assertSame('maintenance', $root->state());

        $page = Target::fromPath('/about');
        $this->assertSame('/about', $page->basePath());
        $this->assertNull($page->state());
    }
}
