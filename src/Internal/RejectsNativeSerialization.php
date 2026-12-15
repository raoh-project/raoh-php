<?php

declare(strict_types=1);

namespace Raoh\Internal;

/**
 * Refuses PHP's native serialization of an object of the library, both ways. A constructor or a
 * factory is what makes an object's invariants hold, and `unserialize()` makes an object without
 * either, so an object the library accepts is one that came through them. What a program writes
 * on purpose, such as `Issues::toJsonList()`, is not affected.
 *
 * `__serialize()` and `__unserialize()` refuse the `O:` form. Before PHP 8.6, the legacy `C:` form
 * made an object of a class without `Serializable` with none of its properties set, after a
 * warning, without calling `__unserialize()` (php/php-src#22058); a class that uses this trait
 * implements `\Serializable` so that `unserialize()` and `serialize()` refuse that form too. It
 * does not mean the object can be serialized.
 *
 * Once the oldest PHP the library supports is 8.6, remove `\Serializable` from every class that
 * uses this trait, and `serialize()` and `unserialize()` from it.
 *
 * Every method is final, so that a class that extends one of the library's does not take the
 * refusal back.
 *
 * @internal
 */
trait RejectsNativeSerialization
{
    /**
     * @internal
     * @return array<mixed>
     */
    final public function __serialize(): array
    {
        throw new \LogicException('Serialization of ' . static::class . ' is not supported');
    }

    /**
     * @internal
     * @param array<mixed> $data
     */
    final public function __unserialize(array $data): void
    {
        throw new \LogicException('Unserialization of ' . static::class . ' is not supported');
    }

    /**
     * @internal
     */
    final public function serialize(): ?string
    {
        throw new \LogicException('Serialization of ' . static::class . ' is not supported');
    }

    /**
     * @internal
     */
    final public function unserialize(string $data): void
    {
        throw new \LogicException('Unserialization of ' . static::class . ' is not supported');
    }
}
