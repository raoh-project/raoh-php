<?php

declare(strict_types=1);

namespace Raoh\Input;

use Raoh\Absent;
use Raoh\Internal\Number\Floats;
use Raoh\Internal\RejectsNativeSerialization;
use Raoh\Notation199x\ScalarValues;

/**
 * Reads a PHP value as a value of the input model. Every decoder asks this class, and nothing
 * else, what its input is, so what a PHP value counts as is decided in one place; code that hands
 * PHP values on to another reader of the input model asks the same, and reads them as the
 * decoders do.
 *
 * What {@see Json::parse()} gives is the input model itself. A decoder also reads what an
 * application already has: an associative array or a stdClass is an object, a list is an array,
 * and an int or a float is a number, read as the number it is and not as the text it once was
 * (`json_decode` has already turned `1.50` into 1.5). `[]` is both an empty object and an empty
 * array, since PHP does not tell them apart. {@see Absent} is the value of a member that is not
 * there.
 *
 * {@see kind()} is read from the readers below and from nothing else, so a value is of a kind
 * exactly when the reader of that kind gives it: a value whose text, members or lexeme cannot be
 * read is {@see Kind::Outside}, whatever PHP type it has.
 *
 * What is read is data and nothing an application computes: an array, a `stdClass` and not a
 * class extending it, whose property hooks would run, and the final classes of this library. A
 * kind says how a value is held, not that a decoder takes it: a number is the lexeme of a JSON
 * number, which `decimal()` still refuses when its scale is past what the input model holds, and
 * whether a field that is not there, or a value of another kind, is refused is the decoder's to
 * say. A decoder that refuses a value as not of its kind names it in `type_mismatch` as
 * {@see actual()} does: in PHP's words for a value the input model has no place for, as the
 * specification lets an implementation that reads host values say.
 *
 * Every function here is total: it answers for any PHP value, runs no code of the application's,
 * and never throws.
 */
final class InputModel implements \Serializable
{
    use RejectsNativeSerialization;

    private function __construct()
    {
    }

    /**
     * The kind of the value.
     */
    public static function kind(mixed $in): Kind
    {
        return match (true) {
            $in instanceof Absent => Kind::Missing,
            $in === null => Kind::Null,
            is_bool($in) => Kind::Boolean,
            self::text($in) !== null => Kind::String,
            self::lexeme($in) !== null => Kind::Number,
            $in === [] => Kind::ArrayOrObject,
            self::elements($in) !== null => Kind::Array,
            self::members($in) !== null => Kind::Object,
            default => Kind::Outside,
        };
    }

    /**
     * The kind of the value as the `actual` of a type mismatch names it: one of the specification's
     * words for a value of the input model, and what a value outside it is in PHP's words. It is
     * always text, whatever the value: what describes an input an issue cannot hold is read as
     * warily as the input.
     */
    public static function actual(mixed $in): string
    {
        return match (self::kind($in)) {
            Kind::Missing => 'missing',
            Kind::Null => 'null',
            Kind::Boolean => 'boolean',
            Kind::Number => 'number',
            Kind::String => 'string',
            Kind::Array, Kind::ArrayOrObject => 'array',
            Kind::Object => 'object',
            Kind::Outside => match (true) {
                is_string($in) => 'non-UTF-8 string',
                is_float($in) => is_nan($in) ? 'NAN' : 'INF',
                is_array($in) => 'array with a non-UTF-8 key',
                self::isStdClass($in) => 'stdClass with a non-UTF-8 property name',
                default => self::typeName($in),
            },
        };
    }

    /**
     * What the value is in PHP's words, as `get_debug_type` gives it, where that is text: a class
     * name is the application's, and PHP lets one hold bytes that are not UTF-8, which no issue
     * can say.
     */
    private static function typeName(mixed $in): string
    {
        return self::text(get_debug_type($in)) ?? 'object of a class with a non-UTF-8 name';
    }

    /**
     * The value as text, or null when it is not a string of Unicode scalar values.
     */
    public static function text(mixed $in): ?string
    {
        return is_string($in) && self::isText($in) ? $in : null;
    }

    /**
     * The lexeme of a number, or null when the value is not one. It is the text of a JSON number,
     * as written for a {@see JsonNumber}, which says nothing of whether a decoder can hold it.
     *
     * A PHP float is written as the canonical decimal of the float64 it is, by the specification's
     * own algorithm, with a fraction or an exponent so that it is never read as an integer. Nothing
     * PHP prints a float with is used: what `var_export`, `json_encode` and a string cast write
     * follows the `serialize_precision` and `precision` settings of the php.ini in use.
     */
    public static function lexeme(mixed $in): ?string
    {
        return match (true) {
            $in instanceof JsonNumber => $in->lexeme,
            is_int($in) => (string) $in,
            is_float($in) && is_finite($in) => Floats::messageForm($in, 64),
            default => null,
        };
    }

    /**
     * The elements of an array, or null when the value is not one. `[]` is one.
     *
     * @return list<mixed>|null
     */
    public static function elements(mixed $in): ?array
    {
        return is_array($in) && array_is_list($in) ? $in : null;
    }

    /**
     * The members of an object, by name, or null when the value is not one. `[]` is one.
     *
     * A PHP array keys a name such as "1" as the int 1; the names are the keys as PHP gives them.
     *
     * @return array<array-key, mixed>|null
     */
    public static function members(mixed $in): ?array
    {
        if ($in instanceof JsonObject) {
            return iterator_to_array($in->members());
        }
        if (self::isStdClass($in)) {
            $in = get_object_vars($in);
        } elseif (!is_array($in) || ($in !== [] && array_is_list($in))) {
            return null;
        }
        return self::hasTextKeys($in) ? $in : null;
    }

    /**
     * Whether the value is a `stdClass` and of no class that extends it: such a class can give a
     * property a hook, which reading its properties would run.
     *
     * @phpstan-assert-if-true \stdClass $in
     */
    private static function isStdClass(mixed $in): bool
    {
        return is_object($in) && $in::class === \stdClass::class;
    }

    private static function isText(string $s): bool
    {
        return ScalarValues::invalidUtf8At($s) === null;
    }

    /**
     * @param array<array-key, mixed> $a
     */
    private static function hasTextKeys(array $a): bool
    {
        foreach ($a as $k => $_) {
            if (is_string($k) && !self::isText($k)) {
                return false;
            }
        }
        return true;
    }
}
