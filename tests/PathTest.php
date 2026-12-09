<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\TestCase;
use Raoh\EvaluationLimitExceededException;
use Raoh\Issue;
use Raoh\Path;

class PathTest extends TestCase
{
    public function testRootIsEmptyPointer(): void
    {
        $this->assertSame('', Path::root()->toJsonPointer());
    }

    public function testAppendSingleSegment(): void
    {
        $this->assertSame('/email', Path::root()->append('email')->toJsonPointer());
    }

    public function testAppendMultipleSegments(): void
    {
        $path = Path::root()->append('address')->append('city');
        $this->assertSame('/address/city', $path->toJsonPointer());
    }

    public function testSegments(): void
    {
        $path = Path::root()->append('a')->append('b')->append('c');
        $this->assertSame(['a', 'b', 'c'], $path->segments());
    }

    public function testRootHasEmptySegments(): void
    {
        $this->assertSame([], Path::root()->segments());
    }

    public function testAppendPath(): void
    {
        $base = Path::root()->append('user');
        $suffix = Path::root()->append('address')->append('city');
        $this->assertSame('/user/address/city', $base->appendPath($suffix)->toJsonPointer());
    }

    public function testOf(): void
    {
        $path = Path::of('foo', 'bar', 'baz');
        $this->assertSame('/foo/bar/baz', $path->toJsonPointer());
    }

    public function testJsonPointerEscaping(): void
    {
        $path = Path::root()->append('a~b')->append('c/d');
        $this->assertSame('/a~0b/c~1d', $path->toJsonPointer());
    }

    /**
     * Entering a lazy changes the run, not the location: a path is `==` to its location, at its
     * own node and at the nodes above it, however deep in lazy decoders the run was at each.
     */
    public function testAPathInsideLazyDecodersIsEqualToItsLocation(): void
    {
        $inside = self::deepestAt(Path::of('a'))->append('b');

        $this->assertTrue($inside == Path::of('a', 'b'));
        $this->assertEquals(Path::of('a', 'b'), $inside);
        $this->assertEquals(Path::root(), Path::root()->enterLazy());
        $this->assertSame('/a/b', $inside->toJsonPointer());
    }

    /** A path made from one a run gave is part of that run, appended to or appending another. */
    public function testAPathMadeFromAnotherKeepsItsRun(): void
    {
        $deepest = self::deepestAt(Path::root());

        foreach ([$deepest->append('x'), $deepest->appendPath(Path::of('x')), $deepest->appendPath(Path::root())] as $made) {
            try {
                $made->enterLazy();
                $this->fail('a path made from the deepest one entered another lazy');
            } catch (EvaluationLimitExceededException) {
                $this->addToAssertionCount(1);
            }
        }
        // A path appended keeps its location and leaves its run behind.
        self::deepestAt(Path::root()->appendPath($deepest->append('x')));
    }

    /**
     * An issue keeps where it is and not how deep the run was there, and so does an issue rebased
     * under a path a run gave.
     */
    public function testAnIssueKeepsItsPathWithoutTheRun(): void
    {
        $deepest = self::deepestAt(Path::of('a'));
        $made = Issue::of($deepest->append('b'), 'c', 'm');
        $rebased = Issue::of(Path::of('b'), 'c', 'm')->rebase($deepest);

        foreach ([$made, $rebased] as $issue) {
            $this->assertEquals(Path::of('a', 'b'), $issue->path);
            self::deepestAt($issue->path);
            self::deepestAt($issue->path->append('c'));
        }
    }

    /** $path as deep in lazy decoders as a run goes; it throws if the run was deeper already. */
    private static function deepestAt(Path $path): Path
    {
        for ($i = 0; $i < Path::LAZY_DEPTH_LIMIT; $i++) {
            $path = $path->enterLazy();
        }
        return $path;
    }
}
