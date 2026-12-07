<?php

declare(strict_types=1);

namespace Raoh\Input;

/**
 * What a PHP value is as a value of the input model, as {@see InputModel::kind()} reads it.
 *
 * The kinds of the input model, and {@see Missing} for a member that is not there, are those the
 * specification names. Two are PHP's own. {@see ArrayOrObject} is `[]`, which PHP does not tell
 * apart: every decoder of an array reads it as the empty array and every decoder of an object as
 * the empty object, and a reader that takes it for either adds what the value does not say.
 * {@see Outside} is a value the input model has no place for, which every decoder refuses as a
 * type mismatch whose `actual` is {@see InputModel::actual()}.
 */
enum Kind
{
    case Missing;
    case Null;
    case Boolean;
    case Number;
    case String;
    case Array;
    case Object;
    case ArrayOrObject;
    case Outside;
}
