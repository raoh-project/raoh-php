<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\TestCase;
use Raoh\Issue;
use Raoh\Issues;
use Raoh\Path;
use Raoh\Result;

/**
 * The lines the specification's "Issues in a log" fixes, for a row of its table each, in a path
 * and in a message.
 */
final class IssuesInALogTest extends TestCase
{
    public function testEachRowOfTheTableIsEscapedInAPathAndInAMessage(): void
    {
        $text = ["nul\u{0}", "tab\t", "lf\n", "cr\r", "esc\u{1b}", "del\u{7f}", "nel\u{85}", "csi\u{9b}",
            "ls\u{2028}", "ps\u{2029}", "rlo\u{202e}", '\\', "\u{1f600}", 'a:b'];
        $issues = Issues::of([
            Issue::of(Path::root(), 'c', implode(' ', $text)),
            Issue::of(Path::of(''), 'c', 'm'),
            Issue::of(Path::of(...$text), 'c', 'm'),
        ]);

        $lines = '(root): nul\u{0} tab\t lf\n cr\r esc\u{1b} del\u{7f} nel\u{85} csi\u{9b} ls\u{2028}'
            . " ps\\u{2029} rlo\\u{202e} \\\\ \u{1f600} a:b\n"
            . "/: m\n"
            . '/nul\u{0}/tab\t/lf\n/cr\r/esc\u{1b}/del\u{7f}/nel\u{85}/csi\u{9b}/ls\u{2028}'
            . "/ps\\u{2029}/rlo\\u{202e}/\\\\/\u{1f600}/a\\u{3a}b: m";
        $this->assertSame($lines, (string) $issues);
        $this->assertSame("Err[{$lines}]", (string) Result::err($issues));
    }
}
