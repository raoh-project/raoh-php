<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Raoh\Builtin\ListDecoder;
use Raoh\Combinator\Combiner;
use Raoh\Decoders as D;
use Raoh\Err;
use Raoh\Issue;
use Raoh\Issues;
use Raoh\Messages;
use Raoh\Path;
use Raoh\Present;
use Raoh\Result;

use function Raoh\Boundary\Array_\Encode\int_;
use function Raoh\Boundary\Array_\Encode\list_;
use function Raoh\Boundary\Array_\Encode\with_default;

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

    public function testAssigningToADefaultADecodeGaveChangesNotTheNextDecode(): void
    {
        $x = 1;
        $dec = D::withDefault(D::list_(D::int_()), [&$x]);
        $given = $dec->decode(null)->getOrThrow();
        $given[0] = 2;
        $this->assertSame([1], $dec->decode(null)->getOrThrow());
    }

    public function testTwoSlotsThatReferToOneValueAreKeptAsTwoCopies(): void
    {
        $x = [1];
        $dec = D::withDefault(D::list_(D::list_(D::int_())), [&$x, ['nested' => &$x]]);
        $x = [2];
        $this->assertSame([[1], ['nested' => [1]]], $dec->decode(null)->getOrThrow());
    }

    public function testAValueWithoutAReferenceIsKeptAsItIs(): void
    {
        $list = [1, 2];
        unset($list[1]);
        $kept = D::withDefault(D::list_(D::int_()), $list)->decode(null)->getOrThrow();
        $kept[] = 3;
        $this->assertSame([0 => 1, 2 => 3], $kept);

        $present = new Present(['a' => [1]]);
        $this->assertSame($present, D::withDefault(D::int_(), $present)->decode(null)->getOrThrow());
        $this->assertSame($present, D::recover(D::int_(), $present)->decode('x')->getOrThrow());
    }

    /**
     * @return iterable<string, array{\Closure(mixed): mixed, string}>
     */
    public static function placesThatTakeAValue(): iterable
    {
        yield 'withDefault' => [static fn (mixed $v): mixed => D::withDefault(D::int_(), $v), 'the default value'];
        yield 'recover' => [static fn (mixed $v): mixed => D::recover(D::int_(), $v), 'the fallback'];
        yield 'metadata' => [static fn (mixed $v): mixed => Issue::of(Path::root(), 'c', 'm', ['a' => $v]), "an issue's metadata"];
        yield 'contains' => [static fn (mixed $v): mixed => D::list_(D::int_())->contains($v), 'the element'];
        yield 'containsAll' => [static fn (mixed $v): mixed => D::list_(D::int_())->containsAll([$v]), 'the elements'];
        yield 'with_default' => [static fn (mixed $v): mixed => with_default(int_(), $v), 'the default value'];
        // These read the metadata to make a message before, or without, an issue keeping it.
        yield 'derived' => [
            static fn (mixed $v): mixed => Issue::derived(Path::root(), 'missing_element', ['expected' => $v]),
            'the metadata expected',
        ];
        yield 'format' => [
            static fn (mixed $v): mixed => Messages::english()->format('missing_element', 'missing_element', ['expected' => $v]),
            'the metadata expected',
        ];
        yield 'a resolver' => [
            static fn (mixed $v): mixed => (Messages::english())('missing_element', ['expected' => $v]),
            'the metadata expected',
        ];
    }

    /**
     * @param \Closure(mixed): mixed $take
     */
    #[DataProvider('placesThatTakeAValue')]
    public function testAnArrayThatHoldsItselfIsRefused(\Closure $take, string $what): void
    {
        $a = [];
        $a[] = &$a;
        $this->expectExceptionObject(new \InvalidArgumentException("{$what} holds itself"));
        $take($a);
    }

    /**
     * @param \Closure(mixed): mixed $take
     */
    #[DataProvider('placesThatTakeAValue')]
    public function testTwoArraysThatHoldEachOtherAreRefused(\Closure $take, string $what): void
    {
        $a = [];
        $b = [&$a];
        $a[] = &$b;
        $this->expectExceptionObject(new \InvalidArgumentException("{$what} holds itself"));
        $take([$a]);
    }

    /**
     * @param \Closure(mixed): mixed $take
     */
    #[DataProvider('placesThatTakeAValue')]
    public function testAPresenceThatHoldsItselfIsRefused(\Closure $take, string $what): void
    {
        $slot = null;
        $present = new Present(['in' => &$slot]);
        $slot = $present;
        $this->expectExceptionObject(new \InvalidArgumentException("{$what} holds itself"));
        $take($present);
    }

    /**
     * A presence made without its constructor can hold itself directly. `unserialize()` no longer
     * makes one, but reflection and a closure bound to the class still do, and no class can refuse
     * them.
     *
     * @param \Closure(mixed): mixed $take
     */
    #[DataProvider('placesThatTakeAValue')]
    public function testAPresenceMadeWithoutItsConstructorHoldingItselfIsRefused(\Closure $take, string $what): void
    {
        $present = (new \ReflectionClass(Present::class))->newInstanceWithoutConstructor();
        \Closure::bind(function (): void {
            $this->value = $this;
        }, $present, Present::class)();
        self::assertSame($present, $present->value);
        $this->expectExceptionObject(new \InvalidArgumentException("{$what} holds itself"));
        $take($present);
    }

    public function testAPresenceHeldInTwoPlacesIsKept(): void
    {
        $present = new Present(1);
        $this->assertSame(
            [$present, [$present]],
            D::withDefault(D::int_(), [$present, [$present]])->decode(null)->getOrThrow(),
        );
    }

    public function testTheEncodersKeepTheDefaultGiven(): void
    {
        $x = 1;
        $encoder = with_default(list_(int_()), [&$x]);
        $x = 2;
        $this->assertSame([1], $encoder->encode(null));
    }

    /**
     * A list of decoders, issues or templates refuses what is not one by its kind, as it did
     * before anything in it was looked into.
     */
    public function testAListOfDecodersIssuesOrTemplatesRefusesAnArrayThatHoldsItselfByItsKind(): void
    {
        $a = [];
        $a['self'] = &$a;
        $refusals = [];
        foreach ([
            static fn (): mixed => new Combiner([$a]),
            static fn (): mixed => Issues::of([$a]),
            static fn (): mixed => Messages::english()->with(['k' => $a]),
            static fn (): mixed => D::discriminate('k', ['a' => $a]),
        ] as $make) {
            try {
                $make();
                $refusals[] = 'nothing';
            } catch (\InvalidArgumentException $e) {
                $refusals[] = $e->getMessage();
            }
        }
        $this->assertSame([
            'combine takes decoders, not array',
            'issues hold Issue values, not array',
            'the template of k is a string, not array',
            'discriminate: the variant a is not a decoder',
        ], $refusals);
    }

    /**
     * @return iterable<string, array{\Closure(ListDecoder<mixed>): ListDecoder<mixed>}>
     */
    public static function operationsThatCompareElements(): iterable
    {
        yield 'unique' => [static fn (ListDecoder $d): ListDecoder => $d->unique()];
        yield 'toSet' => [static fn (ListDecoder $d): ListDecoder => $d->toSet()];
        yield 'contains' => [static fn (ListDecoder $d): ListDecoder => $d->contains(1)];
        yield 'containsAll' => [static fn (ListDecoder $d): ListDecoder => $d->containsAll([1])];
    }

    /**
     * @param \Closure(ListDecoder<mixed>): ListDecoder<mixed> $compare
     */
    #[DataProvider('operationsThatCompareElements')]
    public function testComparingAnElementAMapMadeThatHoldsItselfThrows(\Closure $compare): void
    {
        $a = [];
        $a[] = &$a;
        $dec = $compare(D::list_(D::int_()->map(static fn (int $i): mixed => $a)));
        $this->expectExceptionObject(new \LogicException('a value compared holds itself'));
        $dec->decode([1, 2]);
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
