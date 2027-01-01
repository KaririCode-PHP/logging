<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Redaction;

use KaririCode\Logging\Core\Redaction\ContextStart;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** As much of an array or a decoded object as one record can have. */
final class ContextStartTest extends TestCase
{
    #[Test]
    public function anArrayThatARecordCanHaveStaysTheSame(): void
    {
        self::assertSame([], ContextStart::ofArray([]));
        self::assertSame(['a' => 1, 7 => 2], ContextStart::ofArray(['a' => 1, 7 => 2]));
        self::assertSame(range(1, 10_003), ContextStart::ofArray(range(1, 10_003)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLongerArrayIsCutAfterThreeItemsMoreThanARecordHas(): void
    {
        self::assertSame(range(1, 10_003), ContextStart::ofArray(range(1, 10_004)));

        $names = array_combine(array_map(static fn(int $i): int|string => $i % 2 === 0 ? $i : "k{$i}", range(1, 10_500)), range(1, 10_500));
        self::assertSame(array_slice(array: $names, offset: 0, length: 10_003, preserve_keys: true), ContextStart::ofArray($names), 'with its keys');
    }

    #[Test]
    public function anElementOfACutArrayStaysTheReferenceItWas(): void
    {
        $name = 'Ana';
        $items = ['name' => &$name] + range(1, 10_100);

        $start = ContextStart::ofArray($items);

        self::assertNotNull(\ReflectionReference::fromArrayElement($start, 'name'));
    }

    #[Test]
    public function anObjectGivesItsFieldsByTheirNames(): void
    {
        $city = 'Recife';
        $object = json_decode('{"name":"Ana","7":[1],"":null,"x.y":{"a":1}}');
        self::assertInstanceOf(\stdClass::class, $object);
        $object->city = &$city;

        $fields = ContextStart::ofObject($object);

        self::assertSame(['name', 7, '', 'x.y', 'city'], array_keys($fields));
        self::assertSame(['Ana', [1], null, $object->{'x.y'}, 'Recife'], array_values($fields));
        self::assertNull(\ReflectionReference::fromArrayElement($fields, 'city'), 'the value, not the reference');
        self::assertSame([], ContextStart::ofObject(new \stdClass()));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anObjectWithMoreFieldsIsCutInTheSamePlace(): void
    {
        $fields = array_combine(array_map(static fn(int $i): string => "k{$i}", range(1, 10_500)), range(1, 10_500));

        self::assertSame(ContextStart::ofArray($fields), ContextStart::ofObject((object) $fields));
        self::assertCount(10_003, ContextStart::ofObject((object) $fields));
    }
}
