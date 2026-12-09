<?php

declare(strict_types=1);

namespace Raoh;

/**
 * A decode is a run, and a run can stop before it has an answer: one that would go deeper than
 * 128 {@see Decoders::lazy()} decoders throws {@see EvaluationLimitExceededException}. A stopped
 * run is not an issue and says nothing about whether the input conforms. Any decoder can stop this
 * way, since whether it reaches a `lazy` is not visible from outside it.
 *
 * A decoder you write takes part in the run it is called in: it passes the path it was given, or
 * one made from it with {@see Path::append()}, to every decoder it calls. A decoder called with no
 * path, with {@see Path::root()} or with a path made by {@see Path::of()} starts a run of its own,
 * which goes as deep as any run; how deep recursion across such runs goes is not counted.
 *
 * @template I
 * @template T
 */
interface Decoder
{
    /**
     * Decode input, optionally at a given path.
     * When $path is null, Path::root() is used.
     *
     * @param I $in
     * @param ?Path $path where the input is, used for error reporting, and the run the decode is
     *     part of; pass it, or a path made from it, to the decoders this one calls
     * @return Result<T>
     * @throws EvaluationLimitExceededException when the run would go deeper than 128 `lazy`
     *     decoders, which stops it
     */
    public function decode(mixed $in, ?Path $path = null): Result;
}
