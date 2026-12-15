<?php

declare(strict_types=1);

namespace Raoh\Tests;

/**
 * Where the tests find the Raoh Specification's suite and catalogue: at the commit
 * conformance/spec.lock pins, as scripts/conformance.sh reads them, whatever commit the checkout
 * they come from is at. A test held to a newer catalogue could fail for a change outside the pull
 * request, and one held to an older could pass without a probe the pinned catalogue asks for.
 *
 * The checkout is the one `RAOH_SPECIFICATION_DIR` names, else the clone scripts/conformance.sh
 * makes under conformance/target, else `raoh-specification` beside this repository; the first of
 * them that holds the pinned commit is read. Its files at that commit are written once under
 * conformance/target/specification/<commit>, with `git archive`, which reads the commit and
 * leaves the checkout, its working tree and its HEAD as they are.
 *
 * Where none of them exists, a test that reads the suite is skipped, so that a checkout of
 * raoh-php alone runs the rest; CI sets `RAOH_REQUIRE_SPECIFICATION=1`, under which that fails
 * instead. Where one exists but none holds the pinned commit, every such test fails: what it has
 * is not what this revision of raoh-php is held to, and fetching the commit is what is missing.
 */
final class Specification
{
    private static ?string $root = null;

    private function __construct()
    {
    }

    /**
     * The path of a file of the specification at the pinned commit, such as
     * `suite/core/string.json`, or null where there is no specification to read it from.
     */
    public static function file(string $relative): ?string
    {
        $root = self::root();
        if ($root === null) {
            return null;
        }
        $path = $root . '/' . $relative;
        if (!is_file($path)) {
            throw new \RuntimeException("{$relative} is not in the specification at the pinned commit");
        }
        return $path;
    }

    private static function root(): ?string
    {
        if (self::$root !== null) {
            return self::$root;
        }
        $repo = dirname(__DIR__);
        $lock = json_decode((string) file_get_contents("{$repo}/conformance/spec.lock"), true, 512, JSON_THROW_ON_ERROR);
        $revision = $lock['revision'];
        $extracted = "{$repo}/conformance/target/specification/{$revision}";
        if (is_dir($extracted)) {
            return self::$root = $extracted;
        }

        $named = getenv('RAOH_SPECIFICATION_DIR');
        $candidates = array_filter([
            $named === false || $named === '' ? null : $named,
            "{$repo}/conformance/target/raoh-specification",
            dirname($repo) . '/raoh-specification',
        ]);
        $found = [];
        foreach ($candidates as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $found[] = $dir;
            if (self::git($dir, ['cat-file', '-e', "{$revision}^{commit}"]) !== null) {
                return self::$root = self::extract($dir, $revision, $extracted);
            }
        }
        if ($found !== []) {
            throw new \RuntimeException(
                "the specification commit conformance/spec.lock pins, {$revision}, is in none of "
                . implode(', ', $found) . '; fetch it there',
            );
        }
        if (getenv('RAOH_REQUIRE_SPECIFICATION') === '1') {
            throw new \RuntimeException(
                'no checkout of the specification, and RAOH_REQUIRE_SPECIFICATION is set: looked in '
                . implode(', ', $candidates),
            );
        }
        return null;
    }

    /**
     * Writes the catalogue and the suite of the commit under `$to`, through a directory of its own
     * renamed into place, so a run stopped halfway leaves nothing that reads as extracted.
     */
    private static function extract(string $checkout, string $revision, string $to): string
    {
        $partial = $to . '.partial-' . getmypid();
        if (!mkdir($partial, 0777, true) && !is_dir($partial)) {
            throw new \RuntimeException("cannot make {$partial}");
        }
        $tar = "{$partial}/spec.tar";
        if (self::git($checkout, ['archive', '--format=tar', '-o', $tar, $revision, 'catalog', 'suite']) === null) {
            throw new \RuntimeException("git archive of {$revision} in {$checkout} failed");
        }
        $p = proc_open(['tar', '-xf', $tar, '-C', $partial], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) {
            throw new \RuntimeException('cannot run tar');
        }
        stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        if (proc_close($p) !== 0) {
            throw new \RuntimeException("tar could not extract {$tar}: {$error}");
        }
        unlink($tar);
        if (!rename($partial, $to) && !is_dir($to)) {
            throw new \RuntimeException("cannot move {$partial} to {$to}");
        }
        return $to;
    }

    /**
     * What git writes for the arguments, run in the directory, or null where it fails.
     *
     * @param list<string> $args
     */
    private static function git(string $dir, array $args): ?string
    {
        $p = proc_open(['git', '-C', $dir, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) {
            return null;
        }
        $out = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        return proc_close($p) === 0 ? $out : null;
    }
}
