<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\TestCase;
use Raoh\Combinator\Combiner;
use Raoh\Decoders as D;
use Raoh\Err;
use Raoh\Issue;
use Raoh\Issues;
use Raoh\Messages;
use Raoh\Path;
use Raoh\Present;
use Raoh\Result;

/**
 * A PHP array can hold a reference, which a copy of the array shares. What the library keeps from
 * a caller is what the array held when it was given: assigning through a reference afterwards
 * changes nothing the library holds, and nothing it checked.
 */
class ReferenceSlotTest extends TestCase
{
    public function testAnIssueKeepsItsMetadataAsGiven(): void
    {
        $x = 'given';
        $issue = Issue::of(Path::root(), 'c', 'm', ['a' => [new Present([&$x])]]);
        $x = new \stdClass();
        $this->assertSame(
            [['path' => '', 'code' => 'c', 'message' => 'm', 'meta' => ['a' => [['present' => ['given']]]]]],
            Issues::of([$issue])->toJsonList(),
        );
    }

    public function testIssuesKeepTheIssuesGiven(): void
    {
        $issue = Issue::of(Path::root(), 'c', 'm');
        $issues = Issues::of([&$issue]);
        $issue = 'not an issue';
        $this->assertSame('c', $issues->toArray()[0]->code);
    }

    public function testContainsKeepsTheElementGiven(): void
    {
        $x = 'a';
        $dec = D::list_(D::list_(D::string_()))->contains([&$x]);
        $x = new \stdClass();
        $this->assertSame(['expected' => ['a']], self::meta($dec->decode([['b']])));
    }

    public function testContainsAllKeepsTheElementsGiven(): void
    {
        $x = 'a';
        $dec = D::list_(D::string_())->containsAll([&$x]);
        $x = new \stdClass();
        $this->assertSame(['expected' => ['a'], 'missing' => ['a']], self::meta($dec->decode(['b'])));
    }

    public function testDiscriminateKeepsTheVariantsGiven(): void
    {
        $variant = D::object(D::field('k', D::string_()));
        $dec = D::discriminate('k', ['a' => &$variant]);
        $variant = 'not a decoder';
        $this->assertSame(['a'], $dec->decode(['k' => 'a'])->getOrThrow());
    }

    public function testCombineKeepsTheDecodersGiven(): void
    {
        $decoder = D::string_();
        $combiner = new Combiner([&$decoder]);
        $decoder = 'not a decoder';
        $this->assertSame('x', $combiner->map(static fn (string $s): string => $s)->decode('x')->getOrThrow());
    }

    public function testACatalogueKeepsTheTemplatesGiven(): void
    {
        $template = 'given';
        $messages = Messages::english()->with(['k' => &$template]);
        $template = "\xff";
        $this->assertSame('given', $messages->templates()['k']);
    }

    public function testWithDefaultKeepsTheDefaultGiven(): void
    {
        $x = 1;
        $dec = D::withDefault(D::list_(D::int_()), [&$x]);
        $x = 2;
        $this->assertSame([1], $dec->decode(null)->getOrThrow());
    }

    public function testRecoverKeepsTheFallbackGiven(): void
    {
        $x = 1;
        $dec = D::recover(D::list_(D::int_()), [&$x]);
        $x = 2;
        $this->assertSame([1], $dec->decode('not a list')->getOrThrow());
    }

    /**
     * @param Result<mixed> $result
     * @return array<array-key, mixed>
     */
    private static function meta(Result $result): array
    {
        self::assertInstanceOf(Err::class, $result);
        return $result->issues->toArray()[0]->meta;
    }
}
