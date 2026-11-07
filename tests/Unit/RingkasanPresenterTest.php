<?php

namespace Tests\Unit;

use App\Support\RingkasanPresenter;
use PHPUnit\Framework\TestCase;

class RingkasanPresenterTest extends TestCase
{
    // Nama fungsi diubah agar tidak bentrok dengan PHPUnit
    private function getExpectedResult(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../Fixtures/predictions.json'), true);
    }

    public function test_kpis_match_ai_summary(): void
    {
        $r = $this->getExpectedResult(); // Pemanggilan disesuaikan
        $out = RingkasanPresenter::make($r, fn () => [100, 110, 120]);
        $k = array_column($out['kpis'], 'value', 'key');

        $this->assertSame(sprintf('%02d', $r['summary']['total_drugs']), $k['monitored']);
        $this->assertSame(sprintf('%02d', $r['summary']['by_risk']['tinggi']), $k['high_risk']);
        $this->assertSame(sprintf('%02d', $r['summary']['reorder_suggestions']), $k['reorder']);
        $this->assertSame('—', $k['expiry']);   // belum ada data batch: tidak boleh diisi angka
    }

    public function test_priority_is_top_risk_drug_with_headline(): void
    {
        $r = $this->getExpectedResult(); // Pemanggilan disesuaikan
        $out = RingkasanPresenter::make($r, fn () => []);
        $top = $r['predictions'][0];

        $this->assertSame($top['drug_id'], $out['priority']['drugId']);
        $this->assertSame('Tinggi', $out['priority']['riskLabel']);
        $this->assertStringStartsWith('Diperkirakan habis dalam ±', $out['priority']['headline']);
        $this->assertSame((int) round($top['stockout_probability'] * 100), $out['priority']['probability']);
    }

    public function test_pattern_labels_and_review_list(): void
    {
        $out = RingkasanPresenter::make($this->getExpectedResult(), fn () => [10.4, 20.6, 30]); // Pemanggilan disesuaikan

        $this->assertSame(['W1', 'W2', 'W3'], array_column($out['pattern']['weeks'], 'label'));
        $this->assertSame([10, 21, 30], array_column($out['pattern']['weeks'], 'value'));
        $this->assertCount(3, $out['review']);
        $this->assertStringContainsString('peluang', $out['review'][0]['detail']);
    }

    public function test_no_priority_when_nothing_at_risk(): void
    {
        $r = $this->getExpectedResult(); // Pemanggilan disesuaikan
        $r['predictions'] = array_values(array_filter($r['predictions'], fn ($p) => $p['risk'] === 'rendah'));
        $out = RingkasanPresenter::make($r, fn () => []);

        $this->assertNull($out['priority']);
        $this->assertStringStartsWith('Stok aman', $out['review'][0]['detail']);
    }

    public function test_empty_result_does_not_crash(): void
    {
        $out = RingkasanPresenter::make(['predictions' => [], 'summary' => []], fn () => []);

        $this->assertNull($out['priority']);
        $this->assertNull($out['pattern']);
        $this->assertSame([], $out['review']);
    }
}