<?php

declare(strict_types=1);

namespace Raoh;

use Raoh\Internal\Arguments;
use Raoh\Builtin\BoolDecoder;
use Raoh\Builtin\DecimalDecoder;
use Raoh\Builtin\DictDecoder;
use Raoh\Builtin\DoubleDecoder;
use Raoh\Builtin\FloatDecoder;
use Raoh\Builtin\IntDecoder;
use Raoh\Builtin\Integers;
use Raoh\Builtin\ListDecoder;
use Raoh\Builtin\LongDecoder;
use Raoh\Builtin\ObjectDecoder;
use Raoh\Builtin\StringDecoder;
use Raoh\Combinator\Combiner;
use Raoh\Field\Field;
use Raoh\Field\OptionalField;
use Raoh\Field\OptionalNullableField;
use Raoh\Input\InputModel;
use Raoh\Internal\Input;
use Raoh\Internal\RejectsNativeSerialization;
use Raoh\Internal\Requires;
use Raoh\Internal\Text;
use Raoh\Internal\Number\Floats;
use Raoh\Value\Decimal;
use Raoh\Value\Float32;

/**
 * The decoders of the Raoh Specification, over its input model: what a JSON text denotes, read
 * by {@see Input\Json::parse()}, or the PHP values an application already has (see
 * {@see Input\InputModel}).
 *
 * A null input and an absent one (a member that is not there) both give `required` to the
 * decoders of values; any other kind than the one a decoder reads gives `type_mismatch`.
 */
final class Decoders implements \Serializable
{
    use RejectsNativeSerialization;

    private function __construct()
    {
    }

    // Values

    public static function string_(): StringDecoder
    {
        return new StringDecoder(static function (mixed $in, Path $p): Result {
            $text = InputModel::text($in);
            return $text === null ? Input::mismatch($in, $p, 'string') : Result::ok($text);
        });
    }

    /** An integer within the int32 range, written with no fraction and no exponent. */
    public static function int_(): IntDecoder
    {
        return new IntDecoder(self::integer(IntDecoder::MIN, IntDecoder::MAX, 'integer'));
    }

    /** An integer within the int64 range, written with no fraction and no exponent. */
    public static function long(): LongDecoder
    {
        return new LongDecoder(self::integer(PHP_INT_MIN, PHP_INT_MAX, 'long'));
    }

    /** Any number, rounded once to the nearest float32, given as a {@see Float32}. */
    public static function float_(): FloatDecoder
    {
        return new FloatDecoder(self::floating(32, 'float'));
    }

    /** Any number, rounded once to the nearest float64, a PHP float. */
    public static function double(): DoubleDecoder
    {
        return new DoubleDecoder(self::floating(64, 'double'));
    }

    /** Any number, as a {@see Decimal} at the scale its text gives. */
    public static function decimal(): DecimalDecoder
    {
        return new DecimalDecoder(static function (mixed $in, Path $p): Result {
            $lexeme = Input::isNothing($in) ? null : InputModel::lexeme($in);
            if ($lexeme === null) {
                return Input::mismatch($in, $p, 'number');
            }
            $d = Decimal::fromLexeme($lexeme);
            return $d === null ? Result::issue($p, 'type_mismatch', ['expected' => 'number', 'actual' => 'number']) : Result::ok($d);
        });
    }

    public static function bool_(): BoolDecoder
    {
        return new BoolDecoder(
            static fn (mixed $in, Path $p): Result => is_bool($in) ? Result::ok($in) : Input::mismatch($in, $p, 'boolean'),
        );
    }

    // Structures

    /**
     * An array, each element decoded at the path of its index. The issues of every failing
     * element are given, in index order.
     *
     * @template E
     * @param Decoder<mixed, E> $element
     * @return ListDecoder<E>
     */
    public static function list_(Decoder $element): ListDecoder
    {
        return new ListDecoder(static function (mixed $in, Path $p) use ($element): Result {
            $elements = Input::isNothing($in) ? null : InputModel::elements($in);
            if ($elements === null) {
                return Input::mismatch($in, $p, 'array');
            }
            return Result::traverse(
                $elements,
                static fn (mixed $e, Path $at): Result => $element->decode($e, $at),
                $p,
            );
        });
    }

    /**
     * An object whose every member's value is decoded, at the path of its name.
     *
     * @template V
     * @param Decoder<mixed, V> $value
     * @return DictDecoder<V>
     */
    public static function dict(Decoder $value): DictDecoder
    {
        return new DictDecoder(static function (mixed $in, Path $p) use ($value): Result {
            $members = Input::isNothing($in) ? null : InputModel::members($in);
            if ($members === null) {
                return Input::mismatch($in, $p, 'object');
            }
            $failed = [];
            $values = [];
            foreach ($members as $name => $v) {
                $r = $value->decode($v, $p->append((string) $name));
                if ($r instanceof Ok) {
                    $values[$name] = $r->value;
                } else {
                    assert($r instanceof Err);
                    $failed[] = $r->issues;
                }
            }
            return $failed === [] ? Result::ok($values) : Result::err(Issues::concat(...$failed));
        });
    }

    /**
     * The fields' values, as a list. See {@see ObjectDecoder}.
     *
     * @param Decoder<mixed, mixed> ...$fields
     */
    public static function object(Decoder ...$fields): ObjectDecoder
    {
        return new ObjectDecoder(...$fields);
    }

    /**
     * As object, also failing with `unknown_field` for every member no field names.
     *
     * @param FieldDecoder<mixed, mixed> ...$fields
     * @return Decoder<mixed, list<mixed>>
     */
    public static function strictObject(FieldDecoder ...$fields): Decoder
    {
        return (new ObjectDecoder(...$fields))->strict();
    }

    /**
     * @template T
     * @param Decoder<mixed, T> $decoder
     * @return Field<T>
     */
    public static function field(string $name, Decoder $decoder): Field
    {
        return new Field($name, $decoder);
    }

    /**
     * @template T
     * @param Decoder<mixed, T> $decoder
     * @return OptionalField<T>
     */
    public static function optionalField(string $name, Decoder $decoder): OptionalField
    {
        return new OptionalField($name, $decoder);
    }

    /**
     * @template T
     * @param Decoder<mixed, T> $decoder
     * @return OptionalNullableField<T>
     */
    public static function optionalNullableField(string $name, Decoder $decoder): OptionalNullableField
    {
        return new OptionalNullableField($name, $decoder);
    }

    /**
     * Combine decoders with error accumulation, spreading their values into the function that
     * {@see Combiner::map()} takes.
     *
     * @param Decoder<mixed, mixed> ...$decoders
     */
    public static function combine(Decoder ...$decoders): Combiner
    {
        return new Combiner(array_values($decoders));
    }

    /**
     * Decodes with the inner decoder, and when the input is an object, also fails with
     * `unknown_field` for every member that is not known and that the inner decoder has not
     * already reported unknown, after the inner decoder's issues. The inner decoder's value is
     * discarded when there is an unknown member.
     *
     * @template T
     * @param Decoder<mixed, T> $dec
     * @param list<string> $knownFields
     * @return Decoder<mixed, T>
     */
    public static function strict(Decoder $dec, array $knownFields): Decoder
    {
        $knownFields = Arguments::texts($knownFields, 'the known fields');
        $inner = $dec;
        $knownSet = array_flip($knownFields);
        return CallableDecoder::of(static function (mixed $in, ?Path $path = null) use ($inner, $knownSet): Result {
            $p = $path ?? Path::root();
            $result = $inner->decode($in, $p);
            $members = Input::isNothing($in) ? null : InputModel::members($in);
            if ($members === null) {
                return $result;
            }
            $reported = [];
            if ($result instanceof Err) {
                foreach ($result->issues->toArray() as $issue) {
                    if ($issue->messageKey === 'unknown_field') {
                        $reported[$issue->path->toJsonPointer()] = true;
                    }
                }
            }
            $unknown = [];
            foreach (array_keys($members) as $name) {
                $name = (string) $name;
                $at = $p->append($name);
                if (!isset($knownSet[$name]) && !isset($reported[$at->toJsonPointer()])) {
                    $unknown[] = Issue::derived($at, 'unknown_field', ['field' => $name]);
                }
            }
            if ($unknown === []) {
                return $result;
            }
            $unknown = Issues::of($unknown);
            return Result::err($result instanceof Err ? $result->issues->merge($unknown) : $unknown);
        });
    }

    /**
     * Null for a null input; anything else, an absent value included, goes to the decoder.
     *
     * @template T
     * @param Decoder<mixed, T> $dec
     * @return Decoder<mixed, T|null>
     */
    public static function nullable(Decoder $dec): Decoder
    {
        return CallableDecoder::of(
            static fn (mixed $in, ?Path $path = null): Result => $in === null ? Result::ok(null) : $dec->decode($in, $path),
        );
    }

    /**
     * The default for a null or absent input; anything else goes to the decoder, whose failures
     * are given as they are.
     *
     * The default is the value itself, except that a reference in it, in an array or a
     * {@see Present} it holds, is replaced by the value it refers to now: assigning through the
     * reference, or to a slot of a default a decode gave, does not change the default later. An
     * array or a presence without a reference is kept as it is. A default that holds itself, which
     * only a reference makes, is refused. A function is refused: until 0.9 a callable was called with the issues, and a
     * function kept as the value would be a decoder that silently gives it.
     *
     * @template T
     * @param Decoder<mixed, T> $dec
     * @param T $fallback
     * @return Decoder<mixed, T>
     */
    public static function withDefault(Decoder $dec, mixed $fallback): Decoder
    {
        self::refuseClosure($fallback, 'withDefault', 'the default value itself');
        $default = Arguments::held($fallback, 'the default value');
        return CallableDecoder::of(
            static fn (mixed $in, ?Path $path = null): Result => Input::isNothing($in)
                ? Result::ok($default)
                : $dec->decode($in, $path),
        );
    }

    /**
     * The fallback in place of whatever issues the decoder reports. A stopped run is not issues,
     * and is not replaced.
     *
     * The fallback is the value itself, with a reference in it replaced by the value it refers to
     * now, as {@see withDefault()} keeps its default; a fallback that holds itself is refused. A function is refused: until 0.9 a callable was
     * called with the issues, which {@see recoverWith()} does now.
     *
     * @template T
     * @param Decoder<mixed, T> $dec
     * @param T $fallback
     * @return Decoder<mixed, T>
     */
    public static function recover(Decoder $dec, mixed $fallback): Decoder
    {
        self::refuseClosure($fallback, 'recover', 'recoverWith() for a function of the issues');
        $fallback = Arguments::held($fallback, 'the fallback');
        return self::recoverWith($dec, static fn (): mixed => $fallback);
    }

    /**
     * What the function computes from the issues, in place of whatever issues the decoder
     * reports. A stopped run is not issues: the function is not called for it.
     *
     * @template T
     * @param Decoder<mixed, T> $dec
     * @param callable(Issues): T $recovery
     * @return Decoder<mixed, T>
     */
    public static function recoverWith(Decoder $dec, callable $recovery): Decoder
    {
        return CallableDecoder::of(static function (mixed $in, ?Path $path = null) use ($dec, $recovery): Result {
            $r = $dec->decode($in, $path);
            return $r instanceof Err ? Result::ok($recovery($r->issues)) : $r;
        });
    }

    /**
     * The first candidate that succeeds on the input. When every one reports issues,
     * `one_of_failed` at the input's path, listing in `candidates` the issues of each, by index.
     * A candidate whose run stops ends the run there, and the next is not tried.
     *
     * @template T
     * @param Decoder<mixed, T> ...$candidates
     * @return Decoder<mixed, T>
     */
    public static function oneOf(Decoder ...$candidates): Decoder
    {
        if ($candidates === []) {
            throw new \InvalidArgumentException('oneOf takes at least one decoder');
        }
        $candidates = array_values($candidates);
        return CallableDecoder::of(static function (mixed $in, ?Path $path = null) use ($candidates): Result {
            $p = $path ?? Path::root();
            $failed = [];
            foreach ($candidates as $i => $dec) {
                $r = $dec->decode($in, $p);
                if ($r instanceof Ok) {
                    return $r;
                }
                assert($r instanceof Err);
                $failed[] = ['candidate' => $i, 'issues' => $r->issues];
            }
            return Result::issue($p, 'one_of_failed', ['candidates' => $failed]);
        });
    }

    /**
     * One of the symbols, matched ASCII case-insensitively against what the string decoder gives.
     *
     * The symbols are a list of names, which gives the name as listed, or an enum class: a
     * string-backed enum's symbols are its values, any other enum's its case names, and the
     * decoder gives the case.
     *
     * @param list<string>|class-string<\UnitEnum> $symbols
     * @return Decoder<mixed, mixed>
     */
    public static function enumOf(array|string $symbols, ?StringDecoder $string = null, ?string $message = null): Decoder
    {
        $message = Arguments::message($message);
        $names = [];
        $values = [];
        if (is_string($symbols)) {
            if (!enum_exists($symbols)) {
                throw new \InvalidArgumentException("{$symbols} is not an enum");
            }
            foreach ($symbols::cases() as $case) {
                // The symbols are the enum's names, which an issue lists: they are refused here,
                // as listed ones are, where they are not text, and not where an input misses them.
                $names[] = Arguments::text(
                    $case instanceof \BackedEnum && is_string($case->value) ? $case->value : $case->name,
                    'a symbol of the enum',
                );
                $values[] = $case;
            }
        } else {
            $names = Arguments::texts($symbols, 'the symbols');
            $values = $names;
        }
        if ($names === []) {
            throw new \InvalidArgumentException('enum: there are no symbols');
        }
        Requires::distinctAsciiFold('enum', 'symbols', $names);
        $byName = [];
        foreach ($names as $i => $name) {
            $byName[Text::asciiLower($name)] = $values[$i];
        }
        $allowed = array_map('strval', array_keys($byName));
        sort($allowed, SORT_STRING);
        $string ??= self::string_();
        return CallableDecoder::of(
            static fn (mixed $in, ?Path $path = null): Result => $string->decode($in, $path ?? Path::root())
                ->flatMap(static function (string $v) use ($byName, $allowed, $path, $message): Result {
                    $key = Text::asciiLower($v);
                    return array_key_exists($key, $byName)
                        ? Result::ok($byName[$key])
                        : Result::issue($path ?? Path::root(), 'invalid_format.enum', ['allowed' => $allowed], $message);
                }),
        );
    }

    /**
     * The literal, compared with what the string decoder gives.
     *
     * @return Decoder<mixed, string>
     */
    public static function literal(string $literal, ?StringDecoder $string = null, ?string $message = null): Decoder
    {
        $message = Arguments::message($message);
        $literal = Arguments::text($literal, 'the literal');
        $string ??= self::string_();
        return CallableDecoder::of(
            static fn (mixed $in, ?Path $path = null): Result => $string->decode($in, $path ?? Path::root())
                ->flatMap(static fn (string $v): Result => $v === $literal
                    ? Result::ok($v)
                    : Result::issue($path ?? Path::root(), 'invalid_format.literal', ['expected' => $literal], $message)),
        );
    }

    /**
     * Reads the tag, the string member the field names, and decodes the whole input with the
     * variant the tag names. A tag that names no variant gives `not_allowed` at the field's path.
     *
     * @param array<string, Decoder<mixed, mixed>> $variants
     * @return Decoder<mixed, mixed>
     */
    public static function discriminate(string $field, array $variants): Decoder
    {
        $tag = self::field($field, self::string_());
        return self::tagged($field, $tag, $variants);
    }

    /**
     * As discriminate, except that the tag is what the tag decoder gives for the whole input; its
     * issues are given as they are.
     *
     * @param Decoder<mixed, string> $tag
     * @param array<string, Decoder<mixed, mixed>> $variants
     * @return Decoder<mixed, mixed>
     */
    public static function discriminateBy(string $field, Decoder $tag, array $variants): Decoder
    {
        return self::tagged($field, $tag, $variants);
    }

    /**
     * Lazily-evaluated decoder — useful for recursive/self-referential structures.
     *
     * A run goes at most {@see Path::LAZY_DEPTH_LIMIT} (128) `lazy` decoders deep, counted along
     * the chain of calls that reached it; the depth one field, element or candidate reaches is not
     * carried to the next. A run that would enter the 129th stops there, without calling the
     * supplier: it throws {@see EvaluationLimitExceededException}, which is not an issue, so no
     * decoder recovers from it or tries another candidate. A decoder that calls another as part of
     * the same run passes it the {@see Path} it was given, or one made from it; a decode started
     * from a fresh path, or with none, is a new run with its own limit, and recursion across such
     * runs is the caller's to bound. The limit bounds recursion through `lazy`; it does not promise
     * that every decoder fits on the stack.
     *
     * @template I
     * @template T
     * @param callable(): Decoder<I, T> $supplier
     * @return Decoder<I, T>
     */
    public static function lazy(callable $supplier): Decoder
    {
        return CallableDecoder::of(static function (mixed $in, ?Path $path = null) use ($supplier): Result {
            // Entered first, so a run past the limit never calls the supplier.
            $inside = ($path ?? Path::root())->enterLazy();
            $dec = $supplier();
            if (!$dec instanceof Decoder) {
                throw new \LogicException('lazy: the supplier gave ' . get_debug_type($dec) . ', not a decoder');
            }
            return $dec->decode($in, $inside);
        });
    }

    /**
     * @param Decoder<mixed, string> $tag
     * @param array<string, Decoder<mixed, mixed>> $variants
     * @return Decoder<mixed, mixed>
     */
    private static function tagged(string $field, Decoder $tag, array $variants): Decoder
    {
        if ($variants === []) {
            throw new \InvalidArgumentException('discriminate takes at least one variant');
        }
        Arguments::text($field, 'the tag field');
        // Each variant is copied into a new array as it is checked, so a reference in the given
        // array changes nothing kept.
        $kept = [];
        foreach ($variants as $name => $variant) {
            Arguments::text((string) $name, 'a variant name');
            if (!$variant instanceof Decoder) {
                throw new \InvalidArgumentException("discriminate: the variant {$name} is not a decoder");
            }
            $kept[$name] = $variant;
        }
        $variants = $kept;
        $allowed = array_map('strval', array_keys($variants));
        sort($allowed, SORT_STRING);
        return CallableDecoder::of(static function (mixed $in, ?Path $path = null) use ($field, $tag, $variants, $allowed): Result {
            $p = $path ?? Path::root();
            return $tag->decode($in, $p)->flatMap(
                static function (mixed $name) use ($in, $p, $field, $variants, $allowed): Result {
                    // A tag decoder of discriminateBy may give what is not a string; it names no variant.
                    if (!is_string($name) || !array_key_exists($name, $variants)) {
                        return Result::issue($p->append($field), 'not_allowed', ['allowed' => $allowed]);
                    }
                    return $variants[$name]->decode($in, $p);
                },
            );
        });
    }

    /**
     * @return \Closure(mixed, Path): Result<int>
     */
    private static function integer(int $min, int $max, string $expected): \Closure
    {
        return static function (mixed $in, Path $p) use ($min, $max, $expected): Result {
            $lexeme = Input::isNothing($in) ? null : InputModel::lexeme($in);
            if ($lexeme === null) {
                return Input::mismatch($in, $p, $expected);
            }
            if (preg_match('/\A(-?)([0-9]+)\z/', $lexeme, $m) !== 1) {
                return Result::issue($p, 'type_mismatch', ['expected' => $expected, 'actual' => 'number']);
            }
            $n = Integers::read($m[1] === '-', $m[2], $min, $max);
            return $n === null
                ? Result::issue($p, 'type_mismatch.numeric_range', ['expected' => $expected])
                : Result::ok($n);
        };
    }

    /**
     * @return \Closure(mixed, Path): Result<mixed>
     */
    private static function floating(int $width, string $expected): \Closure
    {
        return static function (mixed $in, Path $p) use ($width, $expected): Result {
            $lexeme = Input::isNothing($in) ? null : InputModel::lexeme($in);
            if ($lexeme === null) {
                return Input::mismatch($in, $p, $expected);
            }
            $v = Floats::fromLexeme($lexeme, $width);
            if (is_infinite($v)) {
                return Result::issue($p, 'type_mismatch.numeric_range', ['expected' => $expected]);
            }
            return Result::ok($width === 32 ? new Float32($v) : $v);
        };
    }

    /**
     * Refuses a function where a value is meant. Until 0.9 recover() and withDefault() called
     * whatever is_callable() said was a function, and kept as a value it would silently be the
     * result: a Closure, an object with __invoke and an array callable are refused. A string is a
     * value, also one that names a function ('date', 'max'), as a default string often does.
     */
    private static function refuseClosure(mixed $value, string $form, string $instead): void
    {
        if (!is_string($value) && is_callable($value)) {
            throw new \InvalidArgumentException("{$form}() takes a value, not a function; use {$instead}");
        }
    }
}
