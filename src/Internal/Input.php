<?php

declare(strict_types=1);

namespace Raoh\Internal;

use Raoh\Result;
use Raoh\Path;
use Raoh\Err;
use Raoh\Absent;
use Raoh\Input\InputModel;

/**
 * What the decoders of values make of what {@see InputModel} reads: nothing, the issue for input
 * they do not read, and the value of a member.
 *
 * @internal
 */
final class Input implements \Serializable
{
    use RejectsNativeSerialization;

    private function __construct()
    {
    }

    /**
     * Whether there is no value: null, or a member that is not there. The decoders of values give
     * `required` for both.
     */
    public static function isNothing(mixed $in): bool
    {
        return $in === null || $in instanceof Absent;
    }

    /**
     * What a decoder of values gives for input it does not read: `required` for nothing, and
     * otherwise `type_mismatch` naming the kind it expected and the kind it found. Every decoder
     * that reports the kind of its input reports it through this.
     *
     * @return Err<never>
     */
    public static function mismatch(mixed $in, Path $p, string $expected): Err
    {
        if (self::isNothing($in)) {
            return Result::issue($p, 'required');
        }
        return Result::issue($p, 'type_mismatch', ['expected' => $expected, 'actual' => InputModel::actual($in)]);
    }

    /**
     * The value of the member of that name, or {@see Absent} when it is not there.
     *
     * @param array<array-key, mixed> $members
     */
    public static function member(array $members, string $name): mixed
    {
        return array_key_exists($name, $members) ? $members[$name] : new Absent();
    }
}
