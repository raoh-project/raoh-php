<?php

declare(strict_types=1);

namespace Raoh\Tests\Fixtures;

use Raoh\Decoder;
use Raoh\DecoderTrait;
use Raoh\Path;
use Raoh\Result;

/**
 * A decoder an application writes itself, with the combinators of {@see DecoderTrait}.
 *
 * @implements Decoder<mixed, string>
 */
final class OwnDecoder implements Decoder
{
    /** @use DecoderTrait<mixed, string> */
    use DecoderTrait;

    public function __construct(public readonly string $prefix)
    {
    }

    public function decode(mixed $in, ?Path $path = null): Result
    {
        return Result::ok($this->prefix . (is_string($in) ? $in : ''));
    }
}
