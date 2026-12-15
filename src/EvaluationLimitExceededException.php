<?php

declare(strict_types=1);

namespace Raoh;

use Raoh\Internal\RejectsNativeSerialization;

/**
 * A run of a decoder stopped before it had an answer, because it would have gone deeper into
 * {@see Decoders::lazy()} decoders than a run goes.
 *
 * A stopped run says nothing about whether the input conforms, so it is not an {@see Issue}: no
 * decoder turns it into one, `recover` does not replace it with its fallback, `oneOf` does not go
 * on to the next candidate, and decoders that gather issues do not go on. It ends the whole run.
 *
 * The exception keeps the limit and where the run stopped, as a location alone: a decode given
 * {@see $path} starts counting `lazy` decoders from none. Its message is
 * made from those two when it is made, and nothing changes any of the three afterwards.
 */
final class EvaluationLimitExceededException extends \RuntimeException implements \Serializable
{
    use RejectsNativeSerialization;

    /** The deepest a run goes into `lazy` decoders. */
    public readonly int $limit;

    /** Where the `lazy` the run did not enter is. */
    public readonly Path $path;

    /**
     * The message writes the path as {@see Path::logText()} does, the root as `the root`.
     *
     * @param Path $path where the `lazy` the run did not enter is
     * @internal
     */
    public function __construct(Path $path)
    {
        $this->limit = Path::LAZY_DEPTH_LIMIT;
        $this->path = $path->located();
        parent::__construct(
            "a run would go deeper than {$this->limit} lazy decoders at " . $this->path->logText('the root'),
        );
    }
}
