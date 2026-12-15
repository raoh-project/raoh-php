<?php

declare(strict_types=1);

namespace Raoh\Internal;

use Raoh\Decoder;
use Raoh\FieldDecoder;
use Raoh\Notation199x\Pattern;

/**
 * The conditions the Raoh Specification puts on the arguments of a form, which
 * `catalog/operations.json` lists under `requires`, one method for each check it names. A form
 * whose arguments break one is not a decoder (spec/decoder-language.md), so every builder of such
 * a form calls the check here before it builds anything, and nothing is left for a value to find.
 *
 * Each refusal is an \InvalidArgumentException whose message says `<form> requires <check>`, as
 * the catalogue names them. tests/RequiresTest.php holds every `requires` entry of the catalogue
 * the tests read to a builder that refuses an argument breaking it and builds one meeting it.
 *
 * @internal
 */
final class Requires implements \Serializable
{
    use RejectsNativeSerialization;

    private function __construct()
    {
    }

    /**
     * `ordered`: the lower bound is not greater than the upper. `$order` is the lower compared
     * with the upper, by the order the operation itself compares values with.
     */
    public static function ordered(string $form, int $order, string $lower, string $upper): void
    {
        if ($order > 0) {
            throw new \InvalidArgumentException(
                "{$form} requires ordered {$lower} and {$upper}: {$lower} is greater than {$upper}",
            );
        }
    }

    /**
     * `distinct`: no two values are the same. `$keys` are the values as the value model compares
     * them, one string for each.
     *
     * @param list<string> $keys
     */
    public static function distinct(string $form, string $arg, array $keys): void
    {
        if (self::repeats($keys)) {
            throw new \InvalidArgumentException("{$form} requires distinct {$arg}: a value is given twice");
        }
    }

    /**
     * `distinct_ascii_fold`: no two symbols are the same when A-Z are read as a-z.
     *
     * @param list<string> $symbols
     */
    public static function distinctAsciiFold(string $form, string $arg, array $symbols): void
    {
        if (self::repeats(array_map(Text::asciiLower(...), $symbols))) {
            throw new \InvalidArgumentException(
                "{$form} requires distinct_ascii_fold {$arg}: two are the same when A-Z are read as a-z",
            );
        }
    }

    /**
     * `nonzero`: the value is not zero.
     */
    public static function nonzero(string $form, string $arg, bool $isZero): void
    {
        if ($isZero) {
            throw new \InvalidArgumentException("{$form} requires nonzero {$arg}");
        }
    }

    /**
     * `nonempty`: the list has an element.
     *
     * @param array<mixed> $elements
     */
    public static function nonempty(string $form, string $arg, array $elements): void
    {
        if ($elements === []) {
            throw new \InvalidArgumentException("{$form} requires nonempty {$arg}");
        }
    }

    /**
     * `pattern`: the text is a pattern of the specification's pattern language (spec/pattern.md),
     * within its limits. Gives the pattern read.
     */
    public static function pattern(string $form, string $arg, string $text): Pattern
    {
        $read = Pattern::read($text);
        if (!$read instanceof Pattern) {
            throw new \InvalidArgumentException("{$form} requires pattern {$arg}: not a pattern: {$text}");
        }
        return $read;
    }

    /**
     * `named_fields`: every field names the member it reads; a flat field, any decoder that is not
     * a {@see FieldDecoder}, reads the whole input. Gives the names, in the order of the fields.
     *
     * @param list<Decoder<mixed, mixed>> $fields
     * @return list<string>
     */
    public static function namedFields(string $form, string $arg, array $fields): array
    {
        $names = [];
        foreach ($fields as $field) {
            if (!$field instanceof FieldDecoder) {
                throw new \InvalidArgumentException(
                    "{$form} requires named_fields {$arg}: a flat field reads members no name tells",
                );
            }
            $names[] = $field->fieldName();
        }
        return $names;
    }

    /**
     * `distinct_members`: no two properties write the same member.
     *
     * @param list<string> $members
     */
    public static function distinctMembers(string $form, string $arg, array $members): void
    {
        if (self::repeats($members)) {
            throw new \InvalidArgumentException("{$form} requires distinct_members {$arg}: two write one member");
        }
    }

    /**
     * Whether a string occurs twice.
     *
     * @param list<string> $strings
     */
    private static function repeats(array $strings): bool
    {
        $seen = [];
        foreach ($strings as $s) {
            if (isset($seen[$s])) {
                return true;
            }
            $seen[$s] = true;
        }
        return false;
    }
}
