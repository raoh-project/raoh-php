<?php

declare(strict_types=1);

namespace Raoh\Internal;

use Raoh\Notation199x\WhiteSpace;

/**
 * Text read by the Unicode White_Space property of Unicode 18.0.0, whatever version PHP was built
 * with. The text is valid UTF-8.
 *
 * @internal
 */
final class Text implements \Serializable
{
    use RejectsNativeSerialization;

    private function __construct()
    {
    }

    public static function trim(string $s): string
    {
        $start = 0;
        $end = strlen($s);
        while ($start < $end) {
            [$cp, $width] = self::at($s, $start);
            if (!WhiteSpace::contains($cp)) {
                break;
            }
            $start += $width;
        }
        while ($end > $start) {
            $lead = $end - 1;
            while ((ord($s[$lead]) & 0xC0) === 0x80) {
                $lead--;
            }
            [$cp] = self::at($s, $lead);
            if (!WhiteSpace::contains($cp)) {
                break;
            }
            $end = $lead;
        }
        return substr($s, $start, $end - $start);
    }

    public static function isBlank(string $s): bool
    {
        return self::trim($s) === '';
    }

    /**
     * The text for a line of a log, where it can hold text from the input, with the escapes of
     * the specification's "Issues in a log": a backslash as two, a tab, line feed or carriage
     * return as `\t`, `\n` or `\r`, and as `\u{…}` with its code point in lowercase hexadecimal
     * any other of U+0000 to U+001F and U+007F to U+009F, a line or paragraph separator (U+2028,
     * U+2029), and a character of the Unicode property Bidi_Control (U+061C, U+200E, U+200F,
     * U+202A to U+202E, U+2066 to U+2069). The list is fixed by the specification and written as
     * code points, so it does not follow PHP's Unicode version. No input can make one line read as
     * two, or embed, override or isolate a direction, or place a directional mark. The escapes keep
     * the logical text, the characters a program reads from the line, not what a viewer shows:
     * every other character keeps its own direction, seen or not, so a viewer still orders
     * right-to-left letters, and a character that shows nothing such as U+3164, by their own.
     */
    public static function forLog(string $s): string
    {
        return preg_replace_callback(
            '/[\\\\\x{0}-\x{1f}\x{7f}-\x{9f}\x{2028}\x{2029}\x{61c}\x{200e}\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u',
            static fn (array $m): string => match ($m[0]) {
                '\\' => '\\\\',
                "\t" => '\t',
                "\n" => '\n',
                "\r" => '\r',
                default => sprintf('\u{%x}', self::at($m[0], 0)[0]),
            },
            $s,
        ) ?? throw new \LogicException('forLog: the text is not UTF-8');
    }

    /**
     * Text from the input quoted where a message of Raoh's own names it, as the specification's
     * "Issues in a log" says: a double quote, the text written as {@see forLog()} writes it with a
     * double quote in it written as `\"`, and a double quote. Read from the opening double quote an
     * escape or a character at a time, the quotation ends at the first double quote that is not
     * part of an escape, so `"a\\"` quotes `a\`.
     */
    public static function quotedForLog(string $s): string
    {
        return '"' . str_replace('"', '\"', self::forLog($s)) . '"';
    }

    /**
     * A-Z read as a-z, and nothing else: the ASCII case folding the specification asks where it
     * compares ASCII case-insensitively (`toBool`, `enum`, a URI's scheme, a UUID's digits), which
     * strtolower does by locale before PHP 8.2.
     */
    public static function asciiLower(string $s): string
    {
        return strtr($s, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
    }

    /**
     * Reads the \u escape that starts at a byte offset: `\uXXXX`, or the two escapes of a
     * surrogate pair, `\uD83D\uDE00`, which stand for the one character they encode, as JSON
     * and a Java properties file both write a character past the basic plane.
     *
     * Gives the UTF-8 bytes of the character and the offset after the escape, or null when the
     * text there is not an escape of a scalar value: fewer than four hexadecimal digits, or a
     * surrogate that is not one half of a pair.
     *
     * @return array{string, int}|null
     */
    public static function unicodeEscape(string $s, int $at): ?array
    {
        $unit = self::hex4($s, $at);
        if ($unit === null || ($unit >= 0xDC00 && $unit <= 0xDFFF)) {
            return null;
        }
        if ($unit < 0xD800 || $unit > 0xDBFF) {
            return [self::encode($unit), $at + 6];
        }
        $low = self::hex4($s, $at + 6);
        if ($low === null || $low < 0xDC00 || $low > 0xDFFF) {
            return null;
        }
        return [self::encode(0x10000 + (($unit - 0xD800) << 10) + ($low - 0xDC00)), $at + 12];
    }

    /**
     * The UTF-8 bytes of a scalar value.
     */
    public static function encode(int $cp): string
    {
        if ($cp < 0 || $cp > 0x10FFFF || ($cp >= 0xD800 && $cp <= 0xDFFF)) {
            throw new \InvalidArgumentException('not a scalar value: U+' . strtoupper(dechex($cp)));
        }
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | $cp >> 6) . chr(0x80 | $cp & 0x3F);
        }
        if ($cp < 0x10000) {
            return chr(0xE0 | $cp >> 12) . chr(0x80 | $cp >> 6 & 0x3F) . chr(0x80 | $cp & 0x3F);
        }
        return chr(0xF0 | $cp >> 18) . chr(0x80 | $cp >> 12 & 0x3F)
            . chr(0x80 | $cp >> 6 & 0x3F) . chr(0x80 | $cp & 0x3F);
    }

    /**
     * The code unit of `\uXXXX` at the offset, or null.
     */
    private static function hex4(string $s, int $at): ?int
    {
        if (preg_match('/\\G\\\\u([0-9A-Fa-f]{4})/', $s, $m, 0, $at) !== 1) {
            return null;
        }
        return (int) hexdec($m[1]);
    }

    /**
     * The scalar value at a byte offset where a character begins, and its width in bytes.
     *
     * @return array{int, int}
     */
    private static function at(string $s, int $i): array
    {
        $b = ord($s[$i]);
        if ($b < 0x80) {
            return [$b, 1];
        }
        if ($b < 0xE0) {
            return [($b & 0x1F) << 6 | ord($s[$i + 1]) & 0x3F, 2];
        }
        if ($b < 0xF0) {
            return [($b & 0x0F) << 12 | (ord($s[$i + 1]) & 0x3F) << 6 | ord($s[$i + 2]) & 0x3F, 3];
        }
        return [
            ($b & 0x07) << 18 | (ord($s[$i + 1]) & 0x3F) << 12 | (ord($s[$i + 2]) & 0x3F) << 6
                | ord($s[$i + 3]) & 0x3F,
            4,
        ];
    }
}
