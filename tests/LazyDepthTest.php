<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\TestCase;
use Raoh\Decoder;
use Raoh\Decoders;
use Raoh\EvaluationLimitExceededException;
use Raoh\Ok;
use Raoh\Path;
use Raoh\Result;

use function Raoh\Boundary\Array_\field;
use function Raoh\Boundary\Array_\list_of;
use function Raoh\Boundary\Array_\nested;
use function Raoh\Boundary\Array_\object;
use function Raoh\Boundary\Array_\one_of;

/**
 * The tests the Raoh Specification's evaluation.md asks of an implementation that provides `lazy`.
 */
class LazyDepthTest extends TestCase
{
    private const LIMIT = 128;

    /**
     * A decoder of a tree, recursing as one written for real input does: through an object, its
     * `children` field and a list, to a `lazy`. It gives how many levels deep the tree goes, and
     * counts in $supplied how many times its `lazy` supplies a decoder.
     *
     * @return Decoder<mixed, int>
     */
    private static function tree(int &$supplied): Decoder
    {
        return object(field('children', list_of(nested(Decoders::lazy(static function () use (&$supplied): Decoder {
            $supplied++;
            return self::tree($supplied);
        })))))->map(static fn (array $fields): int => 1 + max([0, ...$fields[0]]));
    }

    /**
     * A tree whose root has the given subtrees as children.
     *
     * @param list<mixed> $children
     * @return array<string, mixed>
     */
    private static function node(array $children): array
    {
        return ['children' => $children];
    }

    /**
     * A chain of $levels nodes below the root, built as a value: no JSON reader is in the way.
     *
     * @return array<string, mixed>
     */
    private static function chain(int $levels): array
    {
        $tree = self::node([]);
        for ($i = 0; $i < $levels; $i++) {
            $tree = self::node([$tree]);
        }
        return $tree;
    }

    /** The path of the `lazy` at $levels below the root of a chain. */
    private static function lazyAt(int $levels): Path
    {
        $path = Path::root();
        for ($i = 0; $i < $levels; $i++) {
            $path = $path->append('children')->append('0');
        }
        return $path;
    }

    public function testATreeAsDeepAsTheLimitIsDecodedAndOneLevelDeeperStopsWithoutResolvingTheLazyItDidNotEnter(): void
    {
        $supplied = 0;
        $decoder = self::tree($supplied);

        try {
            $decoder->decode(self::chain(self::LIMIT + 1));
            $this->fail('the run did not stop');
        } catch (EvaluationLimitExceededException $stop) {
            $this->assertSame(self::LIMIT, $stop->limit);
            $this->assertEquals(self::lazyAt(self::LIMIT + 1), $stop->path);
            $this->assertSame(
                'a run would go deeper than 128 lazy decoders at ' . self::lazyAt(self::LIMIT + 1)->toJsonPointer(),
                $stop->getMessage(),
            );
            // Path equality ignores the run, so whether the reported path is part of none is asked
            // by entering lazy decoders from it: as many as a fresh run enters.
            $where = $stop->path;
            for ($i = 0; $i < self::LIMIT; $i++) {
                $where = $where->enterLazy();
            }
            // This lazy supplies a decoder each time it is entered: once for each level it entered.
            $this->assertSame(self::LIMIT, $supplied);
        }

        // The run that stopped leaves nothing behind for the next.
        $r = $decoder->decode(self::chain(self::LIMIT));
        $this->assertInstanceOf(Ok::class, $r);
        $this->assertSame(self::LIMIT + 1, $r->value);
    }

    public function testALazyThatIsItsOwnDecoderStops(): void
    {
        $self = null;
        $self = Decoders::lazy(static function () use (&$self): Decoder {
            assert($self instanceof Decoder);
            return $self;
        });

        try {
            $self->decode('x');
            $this->fail('the run did not stop');
        } catch (EvaluationLimitExceededException $stop) {
            $this->assertEquals(Path::root(), $stop->path);
            $this->assertSame('a run would go deeper than 128 lazy decoders at the root', $stop->getMessage());
        }

        // The message writes a member name for a log; the path keeps it as it is.
        try {
            Decoders::dict($self)->decode(["a\nb\\c\u{7f}\u{2028}:" => 'x']);
            $this->fail('the run did not stop');
        } catch (EvaluationLimitExceededException $stop) {
            $this->assertEquals(Path::of("a\nb\\c\u{7f}\u{2028}:"), $stop->path);
            $this->assertSame(
                'a run would go deeper than 128 lazy decoders at /a\nb\\\\c\u{7f}\u{2028}\u{3a}',
                $stop->getMessage(),
            );
        }
    }

    public function testARunStoppedInsideRecoverStaysStopped(): void
    {
        $supplied = 0;
        $decoder = Decoders::recover(self::tree($supplied), -1);

        $this->expectException(EvaluationLimitExceededException::class);
        $decoder->decode(self::chain(self::LIMIT + 1));
    }

    public function testARunStoppedInTheFirstCandidateDoesNotRunTheSecond(): void
    {
        $supplied = 0;
        $second = 0;
        $decoder = one_of(self::tree($supplied), Decoders::lazy(static function () use (&$second): Decoder {
            $second++;
            return Decoders::bool_();
        }));

        try {
            $decoder->decode(self::chain(self::LIMIT + 1));
            $this->fail('the run did not stop');
        } catch (EvaluationLimitExceededException) {
            $this->assertSame(0, $second);
        }
    }

    public function testTheDepthOneChildOrCandidateReachesIsNotCarriedToTheNext(): void
    {
        $supplied = 0;
        // Each child is the top of a chain as deep as the limit allows below the root.
        $sideBySide = self::node([self::chain(self::LIMIT - 1), self::chain(self::LIMIT - 1)]);
        $r = self::tree($supplied)->decode($sideBySide);
        $this->assertInstanceOf(Ok::class, $r);
        $this->assertSame(self::LIMIT + 1, $r->value);

        $failsAsDeep = self::tree($supplied)->flatMap(
            static fn (int $depth): Result => Result::failAtRoot('deep', "went {$depth} deep and failed"),
        );
        $candidates = one_of($failsAsDeep, self::tree($supplied));
        $this->assertInstanceOf(Ok::class, $candidates->decode(self::chain(self::LIMIT)));
    }
}
