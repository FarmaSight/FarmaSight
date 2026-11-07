<?php

namespace Tests\Unit;

use App\Support\Csv;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    public function test_numbers_in_indonesian_and_english_formats(): void
    {
        $this->assertSame(1500.0, Csv::number('1.500'));
        $this->assertSame(1234.5, Csv::number('1.234,5'));
        $this->assertSame(1234.5, Csv::number('1,234.5'));
        $this->assertSame(12.5, Csv::number('12,5'));
        $this->assertSame(0.125, Csv::number('0.125'));
        $this->assertNull(Csv::number('abc'));
        $this->assertNull(Csv::number(''));
    }

    public function test_dates(): void
    {
        $this->assertSame('2026-09-07', Csv::date('2026-09-07'));
        $this->assertSame('2026-09-07', Csv::date('07/09/2026'));
        $this->assertNull(Csv::date('2026-13-01'));
        $this->assertNull(Csv::date('kemarin'));
    }

    public function test_parse_semicolon_bom_aliases_and_blank_lines(): void
    {
        $p = Csv::parse("\xEF\xBB\xBFKode;Nama Obat\nA;\"Obat; satu\"\n\nB;Dua\n", ['kode' => ['code'], 'nama' => ['nama_obat'], 'satuan' => []]);
        $this->assertCount(2, $p['rows']);
        $this->assertSame('Obat; satu', $p['rows'][0]['nama']);
        $this->assertSame(['satuan'], $p['missing']);
        $this->assertSame([2, 4], $p['line_of']);
    }
}
