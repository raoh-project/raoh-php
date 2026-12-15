<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Raoh\EvaluationLimitExceededException;
use Raoh\Internal\RejectsNativeSerialization;
use Raoh\Issue;
use Raoh\Issues;
use Raoh\Path;
use Raoh\Present;
use Raoh\Tests\Fixtures\OwnDecoder;

/**
 * No object of the library is serialized or restored by PHP's native serialization, so that every
 * object the library accepts came through a constructor or a factory, which makes its invariants
 * hold. Every class under `src/` is held to this, found there rather than listed, so that a class
 * added later is held to it too; an enum is left out, since PHP writes a case by its name and
 * reads it back as the same case.
 *
 * The `C:` form is refused by the library itself while it supports a PHP older than 8.6, which
 * made an object from that form without calling `__unserialize()`: the tests that each class
 * implements `\Serializable` and that the refusal of that form is the library's own
 * `LogicException` go with that support. Once the oldest PHP is 8.6, the test of the `C:` form
 * asks that `unserialize()` refuses it, which PHP then does itself.
 */
class NativeSerializationTest extends TestCase
{
    /**
     * @return iterable<string, array{\ReflectionClass<object>}>
     */
    public static function classes(): iterable
    {
        foreach (SourceTypes::all() as $class) {
            if (!$class->isInterface() && !$class->isTrait() && !$class->isEnum()) {
                yield $class->getName() => [$class];
            }
        }
    }

    /**
     * @return iterable<string, array{\ReflectionClass<object>}>
     */
    public static function concreteClasses(): iterable
    {
        foreach (self::classes() as $name => [$class]) {
            if (!$class->isAbstract()) {
                yield $name => [$class];
            }
        }
    }

    /**
     * @return iterable<string, array{\ReflectionEnum<\UnitEnum>}>
     */
    public static function enums(): iterable
    {
        foreach (SourceTypes::all() as $class) {
            if ($class->isEnum()) {
                yield $class->getName() => [new \ReflectionEnum($class->getName())];
            }
        }
    }

    /**
     * An object made without its constructor stands for every object of the class: the refusal
     * does not look at what the object holds.
     *
     * @param \ReflectionClass<object> $class
     */
    #[DataProvider('concreteClasses')]
    public function testSerializingIsRefused(\ReflectionClass $class): void
    {
        $object = $class->newInstanceWithoutConstructor();
        $this->expectExceptionObject(new \LogicException("Serialization of {$class->getName()} is not supported"));
        serialize($object);
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    #[DataProvider('concreteClasses')]
    public function testRestoringFromTheObjectFormIsRefused(\ReflectionClass $class): void
    {
        $this->expectExceptionObject(new \LogicException("Unserialization of {$class->getName()} is not supported"));
        unserialize(self::form('O', $class->getName()));
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    #[DataProvider('concreteClasses')]
    public function testRestoringFromTheLegacyFormIsRefused(\ReflectionClass $class): void
    {
        $this->expectExceptionObject(new \LogicException("Unserialization of {$class->getName()} is not supported"));
        unserialize(self::form('C', $class->getName()));
    }

    /**
     * An abstract class of the library is held to it too, so that a class that extends it, the
     * library's or an application's, cannot take the refusal back: each method that refuses is
     * the trait's, public and final.
     *
     * @param \ReflectionClass<object> $class
     */
    #[DataProvider('classes')]
    public function testTheRefusalIsTheTraitsAndCannotBeOverridden(\ReflectionClass $class): void
    {
        $trait = (string) (new \ReflectionClass(RejectsNativeSerialization::class))->getFileName();
        $this->assertTrue($class->implementsInterface(\Serializable::class), "{$class->getName()} implements \\Serializable");
        foreach (['__serialize', '__unserialize', 'serialize', 'unserialize'] as $name) {
            $method = $class->getMethod($name);
            $this->assertSame($trait, $method->getFileName(), "{$class->getName()}::{$name}() is the trait's");
            $this->assertTrue($method->isPublic() && $method->isFinal(), "{$class->getName()}::{$name}() is public and final");
        }
    }

    /**
     * @param \ReflectionEnum<\UnitEnum> $enum
     */
    #[DataProvider('enums')]
    public function testAnEnumCaseIsReadBackAsItself(\ReflectionEnum $enum): void
    {
        foreach ($enum->getCases() as $case) {
            $this->assertSame($case->getValue(), unserialize(serialize($case->getValue())));
        }
    }

    public function testAnIssueAConstructorMadeIsNotSerialized(): void
    {
        $issue = Issue::of(Path::root()->append('a'), 'c', 'm', ['k' => 'v']);
        $this->expectExceptionObject(new \LogicException('Serialization of Raoh\Issue is not supported'));
        serialize(['issues' => [$issue]]);
    }

    public function testAThrownStopIsNotSerialized(): void
    {
        $this->expectExceptionObject(
            new \LogicException('Serialization of Raoh\EvaluationLimitExceededException is not supported'),
        );
        serialize(new EvaluationLimitExceededException(Path::root()));
    }

    public function testAnObjectInsideAnArrayIsNotRestored(): void
    {
        $this->expectExceptionObject(new \LogicException('Unserialization of Raoh\Path is not supported'));
        unserialize('a:1:{i:0;' . self::form('O', Path::class) . '}');
    }

    /**
     * The form #17 found, a presence that holds itself directly, is not restored at all.
     */
    public function testAPresenceHoldingItselfIsNotRestored(): void
    {
        $this->expectExceptionObject(new \LogicException('Unserialization of Raoh\Present is not supported'));
        unserialize('O:12:"Raoh\Present":1:{s:5:"value";r:1;}');
    }

    /**
     * What a program writes on purpose is the library's outside form, and is not affected.
     */
    public function testIssuesAreStillWrittenAsJson(): void
    {
        $issues = Issues::of([Issue::of(Path::root()->append('a'), 'c', 'm')]);
        $this->assertSame([['path' => '/a', 'code' => 'c', 'message' => 'm', 'meta' => []]], $issues->toJsonList());
    }

    /**
     * {@see \Raoh\DecoderTrait} gives an application's decoder the combinators, and nothing about
     * how the decoder serializes.
     */
    public function testADecoderAnApplicationWritesKeepsItsOwnSerialization(): void
    {
        $restored = unserialize(serialize(new OwnDecoder('p:')));
        $this->assertInstanceOf(OwnDecoder::class, $restored);
        $this->assertSame('p:x', $restored->decode('x')->getOrThrow());
    }

    private static function form(string $kind, string $class): string
    {
        return sprintf('%s:%d:"%s":0:{}', $kind, strlen($class), $class);
    }
}
