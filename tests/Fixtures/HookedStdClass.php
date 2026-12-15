<?php

declare(strict_types=1);

namespace Raoh\Tests\Fixtures;

/**
 * A class extending stdClass whose property runs code when it is read, as a property hook does
 * from PHP 8.4. Loaded only there.
 */
final class HookedStdClass extends \stdClass
{
    public static int $reads = 0;

    public string $name {
        get {
            self::$reads++;
            throw new \RuntimeException('the hook ran');
        }
    }
}
