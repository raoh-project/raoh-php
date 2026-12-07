<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Raoh\Absent;
use Raoh\CallableDecoder;
use Raoh\Decoder;
use Raoh\Input\InputModel;
use Raoh\Input\JsonNumber;
use Raoh\Input\JsonObject;
use Raoh\Input\Kind;
use Raoh\Ok;
use Raoh\Path;
use Raoh\Result;

use function Raoh\Boundary\Array_\bool_;
use function Raoh\Boundary\Array_\decimal;
use function Raoh\Boundary\Array_\dict;
use function Raoh\Boundary\Array_\list_of;
use function Raoh\Boundary\Array_\string_;

/**
 * {@see InputModel}: what kind each PHP value is, and that the kind, its readers and the decoders
 * read every value alike, so code that hands a value on reads it as a decoder would.
 */
class InputModelTest extends TestCase
{
    /**
     * @return array<string, array{mixed, Kind, string}>
     */
    public static function values(): array
    {
        return [
            'absent' => [new Absent(), Kind::Missing, 'missing'],
            'null' => [null, Kind::Null, 'null'],
            'true' => [true, Kind::Boolean, 'boolean'],
            'false' => [false, Kind::Boolean, 'boolean'],
            'string' => ['a', Kind::String, 'string'],
            'empty string' => ['', Kind::String, 'string'],
            'non-UTF-8 string' => ["\xff", Kind::Outside, 'non-UTF-8 string'],
            'int' => [0, Kind::Number, 'number'],
            'float' => [1.5, Kind::Number, 'number'],
            'negative zero' => [-0.0, Kind::Number, 'number'],
            'NAN' => [NAN, Kind::Outside, 'NAN'],
            'INF' => [INF, Kind::Outside, 'INF'],
            'lexeme' => [new JsonNumber('1.50'), Kind::Number, 'number'],
            'empty array' => [[], Kind::ArrayOrObject, 'array'],
            'list' => [['x', 'y'], Kind::Array, 'array'],
            'associative array' => [['a' => 1], Kind::Object, 'object'],
            'array keyed from 1' => [[1 => 'a'], Kind::Object, 'object'],
            'array with a non-UTF-8 key' => [["\xff" => 1], Kind::Outside, 'array with a non-UTF-8 key'],
            'empty JsonObject' => [new JsonObject(), Kind::Object, 'object'],
            'JsonObject keyed "0"' => [new JsonObject(['0' => 1]), Kind::Object, 'object'],
            'empty stdClass' => [new \stdClass(), Kind::Object, 'object'],
            'stdClass' => [(object) ['a' => 1], Kind::Object, 'object'],
            'stdClass with a non-UTF-8 name' => [
                (object) ["\xff" => 1], Kind::Outside, 'stdClass with a non-UTF-8 property name'],
            'object of another class' => [new \DateTimeImmutable(), Kind::Outside, 'DateTimeImmutable'],
            'closure' => [static fn () => 1, Kind::Outside, 'Closure'],
            'enum case' => [Kind::Null, Kind::Outside, Kind::class],
        ];
    }

    #[DataProvider('values')]
    public function testEachValueIsOfOneKind(mixed $in, Kind $kind, string $actual): void
    {
        $this->assertSame($kind, InputModel::kind($in));
        $this->assertSame($actual, InputModel::actual($in));
    }

    /**
     * A value is of a kind exactly when the reader of that kind gives it, and exactly when the
     * decoder of that kind takes it: there is no second reading for the kind to disagree with.
     */
    #[DataProvider('values')]
    public function testTheKindIsWhatTheReadersAndTheDecodersRead(mixed $in): void
    {
        $kind = InputModel::kind($in);
        $arrays = [Kind::Array, Kind::ArrayOrObject];
        $objects = [Kind::Object, Kind::ArrayOrObject];
        $this->assertSame($kind === Kind::String, InputModel::text($in) !== null);
        $this->assertSame($kind === Kind::Number, InputModel::lexeme($in) !== null);
        $this->assertSame(in_array($kind, $arrays, true), InputModel::elements($in) !== null);
        $this->assertSame(in_array($kind, $objects, true), InputModel::members($in) !== null);

        $any = CallableDecoder::of(static fn (mixed $v, ?Path $p = null): Result => Result::ok($v));
        $this->assertSame($kind === Kind::String, self::takes(string_(), $in));
        $this->assertSame($kind === Kind::Number, self::takes(decimal(), $in));
        $this->assertSame($kind === Kind::Boolean, self::takes(bool_(), $in));
        $this->assertSame(in_array($kind, $arrays, true), self::takes(list_of($any), $in));
        $this->assertSame(in_array($kind, $objects, true), self::takes(dict($any), $in));
    }

    /**
     * @param Decoder<mixed, mixed> $decoder
     */
    private static function takes(Decoder $decoder, mixed $in): bool
    {
        return $decoder->decode($in) instanceof Ok;
    }
}
