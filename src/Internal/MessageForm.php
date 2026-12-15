<?php

declare(strict_types=1);

namespace Raoh\Internal;

use Raoh\Internal\Number\Floats;
use Raoh\Present;

/**
 * How a metadata value is written into a message (the message forms of the specification's
 * issues.md).
 *
 * A PHP float is a float64; a float32 is a {@see \Raoh\Value\Float32}. A decimal, a float32 and a
 * temporal value write their own message form as their string; they are the values
 * {@see Wire::TEXT_VALUES} names, and no other object's string is taken. A list writes its elements
 * between brackets. Other values have no message form.
 *
 * @internal
 */
final class MessageForm implements \Serializable
{
    use RejectsNativeSerialization;

    private function __construct()
    {
    }

    /**
     * The message form of a value of metadata a caller gave, which is first kept as
     * {@see Arguments::held()} keeps a value: one that holds itself is refused, with an
     * \InvalidArgumentException naming it as `$what`, rather than being walked without end.
     */
    public static function of(mixed $v, string $what): ?string
    {
        if (is_array($v) || $v instanceof Present) {
            $v = Arguments::held($v, $what);
        }
        return self::form($v);
    }

    private static function form(mixed $v): ?string
    {
        return match (true) {
            is_string($v) => $v,
            is_int($v) => (string) $v,
            is_bool($v) => $v ? 'true' : 'false',
            is_float($v) => Floats::messageForm($v, 64),
            is_array($v) && array_is_list($v) => self::list($v),
            $v instanceof \UnitEnum => $v->name,
            Wire::isText($v) => (string) $v,
            default => null,
        };
    }

    /**
     * @param list<mixed> $elements
     */
    private static function list(array $elements): ?string
    {
        $forms = [];
        foreach ($elements as $e) {
            $form = self::form($e);
            if ($form === null) {
                return null;
            }
            $forms[] = $form;
        }
        return '[' . implode(', ', $forms) . ']';
    }
}
