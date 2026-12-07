<?php

declare(strict_types=1);

namespace Raoh\Input;

use Raoh\Absent;
use Raoh\Internal\Number\Floats;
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
 * Every function here is total: it answers for any PHP value and never throws. A value the input
 * model has no place for is of no kind a decoder reads, so every decoder gives `type_mismatch`
 * for it, whose `actual` names what was found in PHP's words, as the specification lets an
 * implementation that reads host values say: an object of another class (`DateTimeImmutable`, an
 * uploaded file a framework left in a request array), a resource, a float that is NaN or
 * infinite, a string that is not UTF-8, and an array or a stdClass with a name that is not UTF-8.
 */
final class InputModel
{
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
     * words for a value of the input model, and what a value outside it is in PHP's words.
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
                $in instanceof \stdClass => 'stdClass with a non-UTF-8 property name',
                default => get_debug_type($in),
            },
        };
    }

    /**
     * The value as text, or null when it is not a string of Unicode scalar values.
     */
    public static function text(mixed $in): ?string
    {
        return is_string($in) && self::isText($in) ? $in : null;
    }

    /**
     * The lexeme of a number, or null when the value is not one.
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
        if ($in instanceof \stdClass) {
            $in = get_object_vars($in);
        } elseif (!is_array($in) || ($in !== [] && array_is_list($in))) {
            return null;
        }
        return self::hasTextKeys($in) ? $in : null;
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
