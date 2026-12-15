<?php

declare(strict_types=1);

namespace Raoh;

use Raoh\Internal\RejectsNativeSerialization;

final class Issues implements \Serializable
{
    use RejectsNativeSerialization;

    /**
     * @param list<Issue> $items
     */
    private function __construct(private readonly array $items = [])
    {
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @param list<Issue> $items
     */
    public static function of(array $items): self
    {
        // Each issue is copied into a new list as it is checked, so a reference in the given array
        // changes nothing kept.
        $kept = [];
        foreach ($items as $item) {
            if (!$item instanceof Issue) {
                throw new \InvalidArgumentException('issues hold Issue values, not ' . get_debug_type($item));
            }
            $kept[] = $item;
        }
        return new self($kept);
    }

    /**
     * The issues of each list, in the order the lists are given, made in one step. add() and
     * merge() make a new list holding all the issues each time, so a list grown by them one issue
     * or one list at a time copies what it has at every step, and costs the square of its length;
     * this copies each issue once. The lists may be passed by name; they are taken in the order
     * given.
     */
    public static function concat(self ...$lists): self
    {
        // Lists passed by name come keyed by their names, and array_merge() takes no named
        // arguments, so the lists are spread by position.
        return new self(array_merge(...array_map(static fn (self $l): array => $l->items, array_values($lists))));
    }

    /**
     * These issues and then the issue, as a new list. It copies these issues: to gather many, see
     * {@see concat()}.
     */
    public function add(Issue $issue): self
    {
        return new self([...$this->items, $issue]);
    }

    /**
     * These issues and then the other's, as a new list. It copies both: to gather many lists, see
     * {@see concat()}.
     */
    public function merge(self $other): self
    {
        if ($this->isEmpty()) {
            return $other;
        }
        if ($other->isEmpty()) {
            return $this;
        }
        return new self([...$this->items, ...$other->items]);
    }

    public function isEmpty(): bool
    {
        return empty($this->items);
    }

    /**
     * @return list<Issue>
     */
    public function toArray(): array
    {
        return $this->items;
    }

    /**
     * The issues as lines of a log, each as {@see Issue::__toString()} writes it, in their order,
     * separated by a line feed.
     */
    public function __toString(): string
    {
        return implode("\n", array_map(fn (Issue $i) => (string) $i, $this->items));
    }

    public function rebase(Path $prefix): self
    {
        return new self(array_map(
            fn (Issue $i) => $i->rebase($prefix),
            $this->items,
        ));
    }

    public function resolve(callable $resolver): self
    {
        return new self(array_map(
            fn (Issue $i) => $i->resolve($resolver),
            $this->items,
        ));
    }

    /**
     * @return array<string, list<string>>
     */
    public function flatten(): array
    {
        $result = [];
        foreach ($this->items as $issue) {
            $key = $issue->path->toJsonPointer();
            $result[$key][] = $issue->message;
        }
        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function format(): array
    {
        $root = [];
        foreach ($this->items as $issue) {
            $segments = $issue->path->segments();
            $current = &$root;
            foreach ($segments as $seg) {
                if (!array_key_exists($seg, $current) || !is_array($current[$seg])) {
                    $current[$seg] = [];
                }
                $current = &$current[$seg];
            }
            $current['_errors'][] = $issue->message;
        }
        return $root;
    }

    /**
     * Converts issues to a list of maps suitable for JSON serialization.
     *
     * Deliberately excludes `messageKey`, matching kawasima/raoh's `Issues.toJsonList()`:
     * `messageKey` refines `code` for the message resolver and is not part of the
     * cross-language JSON API contract. Read it from `Issue::$messageKey` directly.
     *
     * @return list<array{path: string, code: string, message: string, meta: array<array-key, mixed>}>
     */
    public function toJsonList(): array
    {
        return array_map(fn (Issue $i) => [
            'path'    => $i->path->toJsonPointer(),
            'code'    => $i->code,
            'message' => $i->message,
            'meta'    => array_map(Internal\Wire::of(...), $i->meta),
        ], $this->items);
    }
}
