<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Raoh\CallableDecoder;
use Raoh\Decoder;
use Raoh\Decoders;
use Raoh\Path;
use Raoh\Result;

/**
 * Every decoder that gathers the issues of its parts, or makes an issue for each unknown member,
 * takes time in proportion to how many issues it gives. An immutable Issues grown one issue or one
 * list at a time copies what it holds at every step, and takes the square of that.
 *
 * Each decoder decodes an input with n failing parts and one with 8n, and the second has to take
 * less than 16 times as long: 8 times is linear, 64 times quadratic. n is the least at which the
 * copies outweigh the rest of the work by enough to tell the two apart. Each time is the least of
 * a few runs, so that a pause of the machine during one run does not count.
 */
class GatheringCostTest extends TestCase
{
    private const N = 500;

    private const RUNS = 3;

    /**
     * Each decoder that gathers issues, with the input that gives it n of them.
     *
     * @return iterable<string, array{\Closure(int): array{Decoder<mixed, mixed>, mixed}}>
     */
    public static function gatherers(): iterable
    {
        $fails = CallableDecoder::of(static fn (mixed $in, ?Path $path = null): Result
            => Result::issue($path ?? Path::root(), 'required'));
        $passes = CallableDecoder::of(static fn (mixed $in, ?Path $path = null): Result => Result::ok(null));
        $members = static function (int $n): array {
            $object = [];
            for ($i = 0; $i < $n; $i++) {
                $object["m{$i}"] = 1;
            }
            return $object;
        };

        yield 'list' => [static fn (int $n): array => [Decoders::list_($fails), array_fill(0, $n, 1)]];
        yield 'dict' => [static fn (int $n): array => [Decoders::dict($fails), $members($n)]];
        yield 'object' => [static fn (int $n): array => [Decoders::object(...array_fill(0, $n, $fails)), 1]];
        yield 'combine' => [static fn (int $n): array => [
            Decoders::combine(...array_fill(0, $n, $fails))->map(static fn (mixed ...$v): int => 0),
            1,
        ]];
        yield 'unknown members of strict' => [static fn (int $n): array => [Decoders::strict($passes, []), $members($n)]];
    }

    /**
     * @param \Closure(int): array{Decoder<mixed, mixed>, mixed} $make
     */
    #[DataProvider('gatherers')]
    public function testTakesTimeInProportionToTheIssues(\Closure $make): void
    {
        [$small, $smallInput] = $make(self::N);
        [$large, $largeInput] = $make(8 * self::N);
        $this->assertCount(self::N, $small->decode($smallInput)->fold(static fn (): array => [], static fn ($i): array => $i->toArray()));
        $this->assertCount(8 * self::N, $large->decode($largeInput)->fold(static fn (): array => [], static fn ($i): array => $i->toArray()));

        $growth = self::time($large, $largeInput) / self::time($small, $smallInput);
        $this->assertLessThan(16, $growth, sprintf('8 times the issues took %.1f times as long', $growth));
    }

    /**
     * @param Decoder<mixed, mixed> $decoder
     */
    private static function time(Decoder $decoder, mixed $input): float
    {
        $least = INF;
        for ($i = 0; $i < self::RUNS; $i++) {
            $start = hrtime(true);
            $decoder->decode($input);
            $least = min($least, hrtime(true) - $start);
        }
        return $least;
    }
}
