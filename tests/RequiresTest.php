<?php

declare(strict_types=1);

namespace Raoh\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Raoh\Decoders as D;

use function Raoh\Boundary\Array_\Encode\object_;
use function Raoh\Boundary\Array_\Encode\property;
use function Raoh\Boundary\Array_\Encode\string_ as stringEncoder;

/**
 * Two symbols of an enum class that A-Z read as a-z make one.
 */
enum CaseFoldingTwins
{
    case Red;
    case RED;
}

/**
 * The conditions the catalogue puts on the arguments of a form, under `requires`, held against
 * raoh-php. spec/decoder-language.md says a form that breaks one is not a decoder, and a case
 * that holds one is rejected, so no case of the suite reaches them, and the conformance runner
 * cannot tell whether raoh-php builds such a decoder.
 *
 * Each condition of each form, on each receiver as the catalogue writes it, has a probe: every
 * builder of the form refuses an argument that breaks it, with an \InvalidArgumentException whose
 * message is the one that builder gives, and builds one that meets it, at its edge where it has one. A
 * probe builds and never decodes, so a check that waited for a value would fail it. The
 * conditions of the catalogue and those the probes cover are the same, so a condition the
 * specification adds, moves to another receiver or drops fails until a probe follows it.
 */
class RequiresTest extends TestCase
{
    /**
     * The probes, each keyed by its contract: the feature, the receiver as the catalogue writes it
     * (none for a constructor or an encoder), the check and the arguments it is on. Each gives the
     * builders that break the condition, each with the message it refuses them with, and those
     * that meet it.
     *
     * @return array<string, array{breaks: list<array{\Closure(): mixed, string}>, meets: list<\Closure(): mixed>}>
     */
    private static function probes(): array
    {
        $ordered = static fn (string $kind, \Closure $d, array $breaks, array $meets): array => [
            "operation.{$kind}.range|{$kind}|ordered|min,max" => [
                'breaks' => [[static fn () => $d()->range(...$breaks), 'range: min must not be greater than max']],
                'meets' => [static fn () => $d()->range(...$meets)],
            ],
        ];
        $between = static fn (string $kind, string $d, array $breaks, array $meets): array => [
            "operation.{$kind}.between|{$kind}|ordered|from,to" => [
                'breaks' => [[static fn () => D::string_()->{$d}()->between(...$breaks), 'between: from must not be after to']],
                'meets' => [static fn () => D::string_()->{$d}()->between(...$meets)],
            ],
        ];
        $field = static fn (string $name) => D::field($name, D::int_());

        return [
            // The bounds may be equal; the float order has -0 below +0, and decimals are compared
            // by value, so 1.0 and 1.00 are equal bounds.
            ...$ordered('int32', D::int_(...), [2, 1], [1, 1]),
            ...$ordered('int64', D::long(...), [PHP_INT_MAX, PHP_INT_MAX - 1], [PHP_INT_MAX, PHP_INT_MAX]),
            ...$ordered('float32', D::float_(...), [0.0, -0.0], [-0.0, 0.0]),
            ...$ordered('float64', D::double(...), [0.0, -0.0], [-0.0, 0.0]),
            ...$ordered('decimal', D::decimal(...), ['1.01', '1.0'], ['1.0', '1.00']),

            // Offset date-times are compared by the instant alone: 10:00+01:00 is 09:00Z.
            ...$between('date', 'date', ['2024-01-02', '2024-01-01'], ['2024-01-01', '2024-01-01']),
            ...$between('time', 'time', ['10:00:01', '10:00'], ['10:00', '10:00:00']),
            ...$between('datetime', 'dateTime', ['2024-01-01T10:00:01', '2024-01-01T10:00'], ['2024-01-01T10:00', '2024-01-01T10:00']),
            ...$between('offset_datetime', 'offsetDateTime', ['2024-01-01T09:00:01Z', '2024-01-01T10:00+01:00'], ['2024-01-01T10:00+01:00', '2024-01-01T09:00Z']),
            ...$between('instant', 'iso8601', ['2024-01-01T09:00:01Z', '2024-01-01T09:00:00Z'], ['2024-01-01T09:00:00Z', '2024-01-01T09:00:00Z']),

            // Distinct as the value model compares: +0 and -0 differ, NaN is NaN, and strings
            // differ in case.
            'operation.int32.oneOf|int32|distinct|allowed' => [
                'breaks' => [[static fn () => D::int_()->oneOf([1, 2, 1]), 'oneOf: the allowed values are not distinct']],
                'meets' => [static fn () => D::int_()->oneOf([1, 2])],
            ],
            'operation.int64.oneOf|int64|distinct|allowed' => [
                'breaks' => [[static fn () => D::long()->oneOf([PHP_INT_MAX, PHP_INT_MAX]), 'oneOf: the allowed values are not distinct']],
                'meets' => [static fn () => D::long()->oneOf([PHP_INT_MAX, PHP_INT_MAX - 1])],
            ],
            'operation.float32.oneOf|float32|distinct|allowed' => [
                'breaks' => [[static fn () => D::float_()->oneOf([NAN, NAN]), 'oneOf: the allowed values are not distinct']],
                'meets' => [static fn () => D::float_()->oneOf([0.0, -0.0, NAN])],
            ],
            'operation.float64.oneOf|float64|distinct|allowed' => [
                'breaks' => [[static fn () => D::double()->oneOf([NAN, NAN]), 'oneOf: the allowed values are not distinct']],
                'meets' => [static fn () => D::double()->oneOf([0.0, -0.0, NAN])],
            ],
            'operation.string.oneOf|string|distinct|allowed' => [
                'breaks' => [[static fn () => D::string_()->oneOf(['a', 'b', 'a']), 'oneOf: the allowed strings are not distinct']],
                'meets' => [static fn () => D::string_()->oneOf(['a', 'A'])],
            ],

            'operation.int32.multipleOf|int32|nonzero|divisor' => [
                'breaks' => [[static fn () => D::int_()->multipleOf(0), 'multipleOf: the divisor must not be zero']],
                'meets' => [static fn () => D::int_()->multipleOf(-1)],
            ],
            'operation.int64.multipleOf|int64|nonzero|divisor' => [
                'breaks' => [[static fn () => D::long()->multipleOf(0), 'multipleOf: the divisor must not be zero']],
                'meets' => [static fn () => D::long()->multipleOf(1)],
            ],
            'operation.decimal.multipleOf|decimal|nonzero|divisor' => [
                'breaks' => [[static fn () => D::decimal()->multipleOf('0.00'), 'multipleOf: the divisor must not be zero']],
                'meets' => [static fn () => D::decimal()->multipleOf('0.01')],
            ],

            'operation.list.containsAll|list<E>|nonempty|elements' => [
                'breaks' => [[static fn () => D::list_(D::int_())->containsAll([]), 'containsAll: the elements must not be empty']],
                'meets' => [static fn () => D::list_(D::int_())->containsAll([1])],
            ],

            'operation.string.pattern|string|pattern|regex' => [
                'breaks' => [[static fn () => D::string_()->pattern('(?=a)a'), 'not a pattern: (?=a)a']],
                'meets' => [static fn () => D::string_()->pattern('[a-z]+')],
            ],

            // Only A-Z are read as a-z: the Kelvin sign is not k.
            'decoder.enum||distinct_ascii_fold|symbols' => [
                'breaks' => [
                    [static fn () => D::enumOf(['Red', 'Green', 'RED']), 'enum: the symbols are not distinct when A-Z are read as a-z'],
                    [static fn () => D::enumOf(CaseFoldingTwins::class), 'enum: the symbols are not distinct when A-Z are read as a-z'],
                ],
                'meets' => [static fn () => D::enumOf(['k', "\u{212A}"])],
            ],

            // strict_object takes fields by its type; an object's strict() and combine's strict()
            // are the same form over any decoders.
            'decoder.strictObject||named_fields|fields' => [
                'breaks' => [
                    [static fn () => D::object($field('a'), D::int_())->strict(), 'a strict object cannot have a flat field'],
                    [static fn () => D::combine($field('a'), D::int_())->strict(static fn (mixed ...$v): int => 0), 'a strict combine cannot have a flat field'],
                ],
                'meets' => [
                    static fn () => D::strictObject($field('a'), D::optionalField('b', D::int_()), D::optionalNullableField('c', D::int_())),
                    static fn () => D::object($field('a'), D::optionalField('b', D::int_()))->strict(),
                    static fn () => D::combine($field('a'), D::optionalNullableField('b', D::int_()))->strict(static fn (mixed ...$v): int => 0),
                ],
            ],

            // Member names differ by their characters alone.
            'encoder.object||distinct_members|properties' => [
                'breaks' => [[static fn () => object_(
                    property('a', static fn (array $v): string => 'x', stringEncoder()),
                    property('b', static fn (array $v): string => 'y', stringEncoder()),
                    property('a', static fn (array $v): string => 'z', stringEncoder()),
                ), 'object_: two properties have the key a']],
                'meets' => [static fn () => object_(
                    property('a', static fn (array $v): string => 'x', stringEncoder()),
                    property('A', static fn (array $v): string => 'y', stringEncoder()),
                )],
            ],
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function contracts(): iterable
    {
        foreach (array_keys(self::probes()) as $contract) {
            yield $contract => [$contract];
        }
    }

    #[DataProvider('contracts')]
    public function testRefusesAnArgumentThatBreaksItAndBuildsOneThatMeetsIt(string $contract): void
    {
        $probe = self::probes()[$contract];
        foreach ($probe['breaks'] as $i => [$build, $says]) {
            try {
                $build();
                $this->fail("{$contract}: breaking argument {$i} was built");
            } catch (\InvalidArgumentException $e) {
                $this->assertSame($says, $e->getMessage(), "{$contract}: breaking argument {$i}");
            }
        }
        foreach ($probe['meets'] as $build) {
            $this->assertIsObject($build(), $contract);
        }
    }

    public function testTheProbesAreTheConditionsOfTheCatalogue(): void
    {
        $file = Specification::file('catalog/operations.json');
        if ($file === null) {
            $this->markTestSkipped('no Raoh Specification to read the catalogue from');
        }
        $catalogue = self::inCatalogue(json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
        $probed = array_keys(self::probes());
        sort($catalogue);
        sort($probed);
        $this->assertSame(
            [],
            array_values(array_diff($catalogue, $probed)),
            'conditions of the catalogue with no probe',
        );
        $this->assertSame(
            [],
            array_values(array_diff($probed, $catalogue)),
            'probes of conditions the catalogue does not have',
        );
    }

    /**
     * Every condition the catalogue puts on the arguments of a form, as `feature|receiver|check|args`.
     * A feature is named as the conformance runner names it; an operation's feature keeps only
     * the kind of its receiver, `list` of `list<E>`, so the receiver is kept as written too.
     *
     * @param array<string, mixed> $operations
     * @return list<string>
     */
    private static function inCatalogue(array $operations): array
    {
        $out = [];
        $add = static function (string $feature, string $receiver, array $form) use (&$out): void {
            foreach ($form['requires'] ?? [] as $r) {
                $out[] = "{$feature}|{$receiver}|{$r['check']}|" . implode(',', $r['args']);
            }
        };
        foreach (['constructors' => 'decoder', 'fields' => 'field', 'encoders' => 'encoder', 'properties' => 'property'] as $section => $prefix) {
            foreach ($operations[$section] as $name => $form) {
                $add("{$prefix}.{$name}", '', $form);
            }
        }
        foreach ($operations['operations'] as $form) {
            foreach ($form['receivers'] as $receiver) {
                $outer = explode('<', $receiver)[0];
                $add('operation.' . ($outer === '*' ? 'any' : $outer) . ".{$form['name']}", $receiver, $form);
            }
        }
        return $out;
    }
}
