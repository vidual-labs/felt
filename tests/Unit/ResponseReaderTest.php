<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ResponseReader;
use PHPUnit\Framework\TestCase;

final class ResponseReaderTest extends TestCase
{
    public function test_it_reads_numbers_and_text_in_either_form(): void
    {
        $reader = ResponseReader::of(['id' => 6003, 'volume' => '1900', 'rating' => '4.6', 'tags' => ['a', 1, null, ['x']]]);

        $this->assertSame('6003', $reader->text('id'));
        $this->assertSame(1900, $reader->int('volume'));
        $this->assertSame(4.6, $reader->float('rating'));
        $this->assertSame(['a', '1'], $reader->texts('tags'));
    }

    public function test_the_first_usable_key_wins(): void
    {
        $reader = ResponseReader::of(['name' => '', 'title' => 'Wine', 'lower_end' => 'n/a', 'lower' => 5]);

        $this->assertSame('Wine', $reader->text('missing', 'name', 'title'));
        $this->assertSame(5, $reader->int('lower_end', 'lower'));
    }

    public function test_missing_or_unusable_values_read_as_empty(): void
    {
        $reader = ResponseReader::of(['list' => 'text', 'object' => 3, 'flag' => true, 'word' => 'many', 'rows' => [['id' => 1], 'text', null]]);

        $this->assertNull($reader->text('flag', 'missing'));
        $this->assertNull($reader->int('word', 'flag'));
        $this->assertNull($reader->float('word'));
        $this->assertSame([], $reader->texts('list'));
        $this->assertSame([], $reader->objects('list'));
        $this->assertNull($reader->object('object')->object('deeper')->text('id'));
        $this->assertCount(1, $reader->objects('rows'));
        $this->assertNull(ResponseReader::of('<html>')->text('id'));
    }
}
