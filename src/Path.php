<?php

declare(strict_types=1);

namespace Raoh;

use Raoh\Internal\Arguments;
use Raoh\Internal\RejectsNativeSerialization;
use Raoh\Internal\Text;

/**
 * Where a value is in the input: the names and indexes from the root to it.
 *
 * A path a decoder is given also carries how many {@see Decoders::lazy()} decoders the run is
 * inside along the chain of calls that reached it. That count is state of the run, not part of
 * the location. It is not a property of the path: PHP's `==` and PHPUnit's `assertEquals` compare
 * every property, the parents' included, so a count kept in one would make two paths that name
 * the same location unequal. It is kept beside the path object instead, and `==`, `assertEquals`,
 * the segments and the JSON Pointer see the location alone. The path an {@see Issue} or a stopped
 * run keeps counts as inside no `lazy` decoder: a decode given it starts a run of its own.
 *
 * A decoder that calls another as part of the same run passes the path it was given, or one made
 * from it with {@see append()} or {@see appendPath()}. A path made with {@see root()} or
 * {@see of()}, or any path that no decoder was given, starts a run of its own.
 */
final class Path implements \Serializable
{
    use RejectsNativeSerialization;

    /**
     * The deepest a run goes into `lazy` decoders. The Raoh Specification fixes it for every
     * implementation.
     */
    public const LAZY_DEPTH_LIMIT = 128;

    private static ?Path $root = null;

    /**
     * How many `lazy` decoders the run is inside, for each path object a run made one deeper or
     * appended to; a path not held here is inside none. Only the path a decoder is given has its
     * count read. The count of a parent is read by nothing, since a path never gives out its
     * parent. An entry goes when its path does, so the entries of the parents of a path an issue
     * keeps last as long as the issue, unread.
     *
     * @var \WeakMap<Path, int>|null
     */
    private static ?\WeakMap $lazyDepths = null;

    private function __construct(
        private readonly ?Path $parent,
        private readonly ?string $head,
    ) {
    }

    public static function root(): self
    {
        return self::$root ??= new self(null, null);
    }

    public static function of(string $first, string ...$rest): self
    {
        $p = self::root()->append($first);
        foreach ($rest as $segment) {
            $p = $p->append($segment);
        }
        return $p;
    }

    /**
     * The path one segment below this one, part of the run this path is part of.
     *
     * @throws \InvalidArgumentException when the segment is not UTF-8, which no member name is
     */
    public function append(string $segment): self
    {
        $path = new self($this, Arguments::text($segment, 'a path segment'));
        // Asked here rather than through lazyDepth() and inRun(): every field and element appends,
        // and a run that enters no lazy reaches neither call.
        if (self::$lazyDepths !== null && isset(self::$lazyDepths[$this])) {
            self::$lazyDepths[$path] = self::$lazyDepths[$this];
        }
        return $path;
    }

    /**
     * This path followed by the other's segments, part of the run this path is part of; the other
     * path's run is not.
     */
    public function appendPath(self $other): self
    {
        $result = $this;
        foreach ($other->segments() as $seg) {
            $result = $result->append($seg);
        }
        return $result;
    }

    /**
     * @return list<string>
     */
    public function segments(): array
    {
        if ($this->parent === null) {
            return [];
        }
        $segs = [];
        $cur = $this;
        while ($cur->parent !== null) {
            $segs[] = (string) $cur->head;
            $cur = $cur->parent;
        }
        return array_reverse($segs);
    }

    /**
     * The path a `lazy` decoder hands the decoder it supplies: this location, one `lazy` deeper in
     * the run.
     *
     * Only {@see Decoders::lazy()} calls it.
     *
     * @throws EvaluationLimitExceededException when the run is already as deep in `lazy` decoders
     *     as a run goes, which stops the run
     * @internal
     */
    public function enterLazy(): self
    {
        $depth = $this->lazyDepth();
        if ($depth >= self::LAZY_DEPTH_LIMIT) {
            throw new EvaluationLimitExceededException($this);
        }
        return self::inRun(new self($this->parent, $this->head), $depth + 1);
    }

    /**
     * This location as an issue keeps it: a path that counts as inside no `lazy` decoder.
     *
     * @internal
     */
    public function located(): self
    {
        if ($this->lazyDepth() === 0) {
            return $this;
        }
        return $this->parent === null ? self::root() : new self($this->parent, $this->head);
    }

    public function toJsonPointer(): string
    {
        if ($this->parent === null) {
            return '';
        }
        $escaped = array_map(
            fn (string $s) => str_replace(['~', '/'], ['~0', '~1'], $s),
            $this->segments()
        );
        return '/' . implode('/', $escaped);
    }

    public function __toString(): string
    {
        return $this->toJsonPointer();
    }

    /**
     * This path for a line of a log: `$root` at the root, and elsewhere the JSON Pointer with the
     * escapes of {@see Text::forLog()} and a colon as `\u{3a}`, so that no member name can make
     * one line read as two or move where the path ends and the message begins. Every text of this
     * library that names a path for a person writes it with this.
     *
     * @internal
     */
    public function logText(string $root): string
    {
        return $this->parent === null
            ? $root
            : str_replace(':', '\u{3a}', Text::forLog($this->toJsonPointer()));
    }

    private function lazyDepth(): int
    {
        return self::$lazyDepths[$this] ?? 0;
    }

    private static function inRun(self $path, int $lazyDepth): self
    {
        if ($lazyDepth > 0) {
            self::$lazyDepths ??= new \WeakMap();
            self::$lazyDepths[$path] = $lazyDepth;
        }
        return $path;
    }
}
