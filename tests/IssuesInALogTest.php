<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\TestCase;
use Raoh\Input\Json;
use Raoh\Issue;
use Raoh\Issues;
use Raoh\Path;
use Raoh\Result;

/**
 * The lines the specification's "Issues in a log" fixes: a path and a message holding every
 * character its table escapes, and the characters just outside each of its ranges, written as they
 * are; the empty path told from the path `/`; the issues keeping their paths and messages as
 * they were; and the JSON reader's own message quoting a member name from the input.
 */
final class IssuesInALogTest extends TestCase
{
    public function testEveryCharacterTheTableEscapesIsEscapedAndItsNeighboursAreNot(): void
    {
        $held = '';
        $escaped = '';
        $ranges = [[0x0, 0x1f], [0x7f, 0x9f], [0x2028, 0x2029], [0x61c, 0x61c], [0x200e, 0x200f],
            [0x202a, 0x202e], [0x2066, 0x2069]];
        foreach ($ranges as [$from, $to]) {
            for ($c = $from; $c <= $to; $c++) {
                $held .= mb_chr($c, 'UTF-8');
                $escaped .= match ($c) {
                    0x9 => '\t',
                    0xa => '\n',
                    0xd => '\r',
                    default => sprintf('\u{%x}', $c),
                };
            }
        }
        $held .= '\\';
        $escaped .= '\\\\';
        $neighbours = "\u{20}\u{7e}\u{a0}\u{61b}\u{61d}\u{200d}\u{2010}\u{2027}\u{202f}\u{2065}\u{206a}";
        $raw = $held . $neighbours . ':';
        $issues = Issues::of([
            Issue::of(Path::of($raw), 'c', $raw),
            Issue::of(Path::root(), 'c', 'at the root'),
            Issue::of(Path::of(''), 'c', 'at the member named by the empty string'),
        ]);

        $lines = '/' . $escaped . str_replace('~', '~0', $neighbours) . '\u{3a}: '
            . $escaped . $neighbours . ":\n"
            . "(root): at the root\n"
            . '/: at the member named by the empty string';
        $this->assertSame($lines, (string) $issues);
        $this->assertSame("Err[{$lines}]", (string) Result::err($issues));
        try {
            Result::err($issues)->getOrThrow();
            $this->fail('getOrThrow() returned');
        } catch (\RuntimeException $e) {
            $this->assertSame("Decode failed:\n{$lines}", $e->getMessage());
        }

        $first = $issues->toArray()[0];
        $this->assertSame($raw, $first->message);
        $this->assertEquals(Path::of($raw), $first->path);
        $this->assertSame('/' . str_replace('~', '~0', $raw), $first->path->toJsonPointer());
    }

    public function testTheJsonReaderQuotesARepeatedMemberName(): void
    {
        // a, a double quote, a line feed, b, U+202E and a backslash, written with JSON's escapes.
        $name = '"a\"\nb\u' . '202e\\\\"';
        try {
            Json::parse("{{$name}:1,{$name}:2}");
            $this->fail('the repeated name was read');
        } catch (\JsonException $e) {
            $this->assertSame('the member name "a\"\nb\u{202e}\\\\" is repeated at byte 36', $e->getMessage());
        }
    }
}
