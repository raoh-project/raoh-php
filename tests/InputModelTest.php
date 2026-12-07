<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Raoh\Absent;
use Raoh\CallableDecoder;
use Raoh\Decoder;
use Raoh\Err;
use Raoh\Input\InputModel;
use Raoh\Input\JsonNumber;
use Raoh\Input\JsonObject;
use Raoh\Input\Kind;
use Raoh\Path;
use Raoh\Result;
use Raoh\Tests\Fixtures\HookedStdClass;

use function Raoh\Boundary\Array_\bool_;
use function Raoh\Boundary\Array_\decimal;
use function Raoh\Boundary\Array_\dict;
use function Raoh\Boundary\Array_\list_of;
use function Raoh\Boundary\Array_\string_;

/**
 * {@see InputModel}: what kind each PHP value is, what each reader gives of it, and that the kind,
 * its readers and the decoders read every value alike, so code that hands a value on reads it as
 * a decoder would.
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
            'lexeme past the scale the model holds' => [new JsonNumber('1e2147483649'), Kind::Number, 'number'],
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
            'class extending stdClass' => [new class extends \stdClass {
                public int $a = 1;
            }, Kind::Outside, 'stdClass@anonymous'],
            'object of another class' => [new \DateTimeImmutable(), Kind::Outside, 'DateTimeImmutable'],
            'resource' => [fopen('php://memory', 'r'), Kind::Outside, 'resource (stream)'],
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
     * decoder of that kind reads it as its kind: there is no second reading for the kind to
     * disagree with. A decoder may still refuse a value of its kind for another reason, as
     * `decimal()` refuses a scale past what the model holds.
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
        $this->assertSame($kind === Kind::String, self::readsAsItsKind(string_(), $in));
        $this->assertSame($kind === Kind::Number, self::readsAsItsKind(decimal(), $in));
        $this->assertSame($kind === Kind::Boolean, self::readsAsItsKind(bool_(), $in));
        $this->assertSame(in_array($kind, $arrays, true), self::readsAsItsKind(list_of($any), $in));
        $this->assertSame(in_array($kind, $objects, true), self::readsAsItsKind(dict($any), $in));
    }

    /**
     * What a reader gives is what the value holds, as it holds it: a lexeme as written and a
     * float's by the specification's algorithm whatever php.ini says, the members of an object
     * that PHP would read as a list, and a value inside another as the very value it is.
     */
    public function testEachReaderGivesWhatTheValueHolds(): void
    {
        $this->assertSame('1.50', InputModel::lexeme(new JsonNumber('1.50')));
        $this->assertSame('-0', InputModel::lexeme(new JsonNumber('-0')));
        $this->assertSame('1e2147483649', InputModel::lexeme(new JsonNumber('1e2147483649')));
        $this->assertSame('-0.0', InputModel::lexeme(-0.0));
        $this->assertSame('0.1', InputModel::lexeme(0.1));
        $this->assertSame('1.0', InputModel::lexeme(1.0));
        $this->assertSame('9223372036854775807', InputModel::lexeme(PHP_INT_MAX));
        $this->assertSame('é', InputModel::text('é'));

        $this->assertSame([0 => 'x'], InputModel::members(new JsonObject(['0' => 'x'])));
        $this->assertNull(InputModel::elements(new JsonObject(['0' => 'x'])));
        $this->assertSame([], InputModel::members(new JsonObject()));
        $this->assertNull(InputModel::elements(new JsonObject()));
        $this->assertSame([], InputModel::members([]));
        $this->assertSame([], InputModel::elements([]));
        $this->assertSame(['a' => 1], InputModel::members((object) ['a' => 1]));

        $absent = new Absent();
        $foreign = new \DateTimeImmutable();
        $this->assertSame([$absent, $foreign], InputModel::elements([$absent, $foreign]));
        $this->assertSame(['a' => $absent, 'b' => $foreign], InputModel::members(['a' => $absent, 'b' => $foreign]));
    }

    /**
     * A property hook of a class extending stdClass is code of the application's, which reading
     * its properties would run: the value is read as no object, and the hook does not run.
     */
    public function testAClassExtendingStdClassIsReadWithoutRunningItsHooks(): void
    {
        if (PHP_VERSION_ID < 80400) {
            $this->markTestSkipped('property hooks are PHP 8.4');
        }
        $in = new HookedStdClass();
        $this->assertSame(Kind::Outside, InputModel::kind($in));
        $this->assertNull(InputModel::members($in));
        $this->assertSame(HookedStdClass::class, InputModel::actual($in));
        $this->assertInstanceOf(Err::class, string_()->decode($in));
        $this->assertInstanceOf(Err::class, dict(string_())->decode($in));
        $this->assertSame(0, HookedStdClass::$reads);
    }

    /**
     * Whether the decoder read the value as of its kind: it gave a value, or refused it for
     * something other than its kind. A refusal for the kind is `required`, or a `type_mismatch`
     * whose `actual` is not what it expected.
     *
     * @param Decoder<mixed, mixed> $decoder
     */
    private static function readsAsItsKind(Decoder $decoder, mixed $in): bool
    {
        $result = $decoder->decode($in);
        if (!$result instanceof Err) {
            return true;
        }
        foreach ($result->issues->toArray() as $issue) {
            if ($issue->path->toJsonPointer() !== '') {
                continue;
            }
            $named = $issue->code === 'type_mismatch' && ($issue->meta['actual'] ?? null) !== ($issue->meta['expected'] ?? null);
            if ($issue->code === 'required' || $named) {
                return false;
            }
        }
        return true;
    }
}
