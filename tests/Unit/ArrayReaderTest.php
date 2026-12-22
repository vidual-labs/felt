<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ArrayReader;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ArrayReaderTest extends TestCase
{
    public function test_it_reads_typed_values(): void
    {
        $reader = new ArrayReader([
            'name' => 'Wine bar',
            'age' => 30.0,
            'on' => false,
            'terms' => [' Wine ', '', 'Food'],
            'nested' => ['items' => [['id' => 1], ['id' => 2]]],
            'none' => null,
        ]);

        $this->assertSame('Wine bar', $reader->string('name'));
        $this->assertSame(30, $reader->int('age'));
        $this->assertFalse($reader->bool('on'));
        $this->assertSame([' Wine ', '', 'Food'], $reader->strings('terms'));
        $this->assertSame(['Wine', 'Food'], $reader->terms('terms'));
        $this->assertSame([1, 2], array_map(static fn (ArrayReader $r): int => $r->int('id'), $reader->object('nested')->objects('items')));
        $this->assertNull($reader->nullableObject('none'));
        $this->assertNull($reader->nullableObject('missing'));
    }

    /**
     * @param  Closure(ArrayReader): mixed  $read
     */
    #[DataProvider('invalidReads')]
    public function test_a_wrong_or_missing_value_names_its_path_but_not_the_value(Closure $read, string $path): void
    {
        $reader = new ArrayReader(['meta' => ['age' => '30 secret', 'terms' => ['a', 1], 'items' => [['id' => 'secret'], 'secret']]]);

        try {
            $read($reader->object('meta'));
            $this->fail('No exception was thrown.');
        } catch (UnexpectedValueException $e) {
            $this->assertStringContainsString('"'.$path.'"', $e->getMessage());
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }
    }

    /**
     * @return array<string, array{Closure(ArrayReader): mixed, string}>
     */
    public static function invalidReads(): array
    {
        return [
            'missing string' => [static fn (ArrayReader $r): string => $r->string('name'), 'meta.name'],
            'numeric string as int' => [static fn (ArrayReader $r): int => $r->int('age'), 'meta.age'],
            'string as bool' => [static fn (ArrayReader $r): bool => $r->bool('age'), 'meta.age'],
            'mixed list' => [static fn (ArrayReader $r): array => $r->strings('terms'), 'meta.terms'],
            'list with a non-object' => [static fn (ArrayReader $r): array => $r->objects('items'), 'meta.items'],
            'missing object' => [static fn (ArrayReader $r): ArrayReader => $r->object('nothing'), 'meta.nothing'],
        ];
    }
}
