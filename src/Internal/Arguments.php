<?php

declare(strict_types=1);

namespace Raoh\Internal;

use Raoh\Notation199x\ScalarValues;
use Raoh\Present;

/**
 * Reads what a caller gives the library: the arguments of a decoder, and the parts of an issue,
 * a path or a catalogue. {@see Input} reads what a decoder is given to decode; this reads
 * everything else, by the same value model, so that both sides of the library hold one rule.
 *
 * A string the library keeps is a string of the value model, a sequence of Unicode scalar
 * values: a PHP string of other bytes is refused, with an \InvalidArgumentException, where it is
 * given. It would otherwise reach an issue's metadata, path or message, which a client writes as
 * JSON and could not. Refusing it where it is given is what lets a decoder never throw once built.
 *
 * @internal
 */
final class Arguments implements \Serializable
{
    use RejectsNativeSerialization;

    private function __construct()
    {
    }

    /**
     * The value as the library keeps it, with no reference in it. A PHP array can hold a reference
     * (`[&$x]`), which a copy of the array shares, so a value kept as given would change when the
     * caller assigns to `$x` afterwards, also after the library checked it; and an array a decode
     * gives back would share the slot, so that assigning to it there changes what the next decode
     * gives. A value the library keeps from a caller that can hold arrays is this one, and what it
     * checks is the value it keeps. A list of decoders, issues or templates holds no array the
     * library looks into, and is copied as it is checked instead.
     *
     * An array that holds a reference, in the value or in an array or a {@see Present} it holds,
     * is built anew in its order from the values its slots refer to now, and a presence that holds
     * one is made anew. An array or a presence that holds none is kept as it is: an array keeps the
     * key `$a[] =` takes next, and a presence is the same object.
     *
     * A PHP array holds itself only through a reference. A presence its constructor made holds
     * itself only through an array, and one made without it, as reflection can, can hold itself
     * directly. The walk keeps the references and the presences it is inside, and one it meets
     * again inside itself is a value that holds itself, refused here with `$refusal`, so every walk
     * the library makes over what it keeps ends. Two slots that refer to one value, and a presence held in two places,
     * without holding themselves, are kept as two copies of it.
     *
     * The value kept is of the same type as the value, which is what the template says.
     *
     * @template T
     * @param T $value
     * @param class-string<\Exception> $refusal
     * @return T
     */
    public static function held(mixed $value, string $what, string $refusal = \InvalidArgumentException::class): mixed
    {
        $inside = [];
        $made = false;
        /** @var T $kept */
        $kept = self::unreferenced($value, $what, $refusal, $inside, $made);
        return $kept;
    }

    /**
     * The value with no reference in it, setting `$made` when that is not the value given.
     *
     * @param class-string<\Exception> $refusal
     * @param array<string, true> $inside the references and presences the walk is in now, a
     *                                    reference by `r` and its id, a presence by `p` and its
     *                                    object id
     */
    private static function unreferenced(mixed $value, string $what, string $refusal, array &$inside, bool &$made): mixed
    {
        if ($value instanceof Present) {
            $presence = 'p' . spl_object_id($value);
            if (isset($inside[$presence])) {
                throw new $refusal("{$what} holds itself");
            }
            $inside[$presence] = true;
            $kept = self::unreferenced($value->value, $what, $refusal, $inside, $made);
            unset($inside[$presence]);
            return $made ? new Present($kept) : $value;
        }
        if (!is_array($value)) {
            return $value;
        }
        $copy = null;
        $at = 0;
        foreach ($value as $key => $element) {
            $id = \ReflectionReference::fromArrayElement($value, $key)?->getId();
            $reference = $id === null ? null : 'r' . $id;
            if ($reference !== null) {
                if (isset($inside[$reference])) {
                    throw new $refusal("{$what} holds itself");
                }
                $inside[$reference] = true;
            }
            $elementMade = false;
            // Only an array or a presence holds anything to walk.
            $kept = is_array($element) || $element instanceof Present
                ? self::unreferenced($element, $what, $refusal, $inside, $elementMade)
                : $element;
            if ($reference !== null) {
                unset($inside[$reference]);
            }
            if ($copy === null && ($reference !== null || $elementMade)) {
                // The slots before this one hold no reference, so a slice of them shares none.
                $copy = array_slice($value, 0, $at, true);
            }
            if ($copy !== null) {
                $copy[$key] = $kept;
            }
            $at++;
        }
        $made = $copy !== null;
        return $copy ?? $value;
    }

    /**
     * A string of Unicode scalar values.
     */
    public static function text(mixed $value, string $what): string
    {
        if (!is_string($value)) {
            throw new \InvalidArgumentException("{$what} is a string, not " . get_debug_type($value));
        }
        $bad = ScalarValues::invalidUtf8At($value);
        if ($bad !== null) {
            throw new \InvalidArgumentException("{$what} is not UTF-8 at byte {$bad}");
        }
        return $value;
    }

    /**
     * The message given to an operation, when one is.
     */
    public static function message(?string $message): ?string
    {
        return $message === null ? null : self::text($message, 'a message');
    }

    /**
     * A list of strings of Unicode scalar values.
     *
     * @param array<array-key, mixed> $values
     * @return list<string>
     */
    public static function texts(array $values, string $what): array
    {
        if (!array_is_list($values)) {
            throw new \InvalidArgumentException("{$what} are a list");
        }
        return array_map(static fn (mixed $v): string => self::text($v, "each of {$what}"), $values);
    }
}
