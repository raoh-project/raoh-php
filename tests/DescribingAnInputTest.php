<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\TestCase;
use Raoh\CallableDecoder;
use Raoh\Err;
use Raoh\Input\InputModel;
use Raoh\Input\Kind;
use Raoh\Path;
use Raoh\Result;

use function Raoh\Boundary\Array_\dict;
use function Raoh\Boundary\Array_\enum_of;
use function Raoh\Boundary\Array_\list_of;
use function Raoh\Boundary\Array_\string_;

/**
 * What describes an input an issue cannot hold is read as warily as the input: a name that comes
 * from the application, such as a class's or an enum case's, can hold bytes that are not UTF-8,
 * and an issue holds only text. A decoder still refuses such an input with an issue, and the issue
 * is written as JSON.
 */
class DescribingAnInputTest extends TestCase
{
    public function testAnObjectOfAClassWithANonUtf8NameIsRefusedWithAnIssueThatIsText(): void
    {
        foreach (["RaohTestsPlain\xff" => '', "RaohTestsStd\xff" => ' extends \stdClass'] as $name => $extends) {
            if (!class_exists($name, false)) {
                eval("final class {$name}{$extends} {}");
            }
            $in = new $name();
            $this->assertSame(Kind::Outside, InputModel::kind($in));
            $this->assertSame('object of a class with a non-UTF-8 name', InputModel::actual($in));

            // The input itself, and the same object made twice by a function given to a list.
            $same = CallableDecoder::of(static fn (mixed $v, ?Path $p = null): Result => Result::ok($in));
            foreach ([[string_(), $in], [dict(string_()), $in], [list_of($same)->unique(), [1, 2]]] as [$decoder, $input]) {
                $read = $decoder->decode($input);
                $this->assertInstanceOf(Err::class, $read);
                $json = json_encode($read->issues->toJsonList(), JSON_THROW_ON_ERROR);
                $this->assertStringContainsString('object of a class with a non-UTF-8 name', $json);
            }
        }
    }

    public function testAnEnumWhoseSymbolIsNotTextIsRefusedWhereTheDecoderIsMade(): void
    {
        $name = 'RaohTestsSymbols';
        if (!enum_exists($name, false)) {
            eval("enum {$name} { case A; case B\xff; }");
        }
        $this->expectException(\InvalidArgumentException::class);
        enum_of($name);
    }
}
