<?php

namespace Tests\Unit;

use App\Forecast\Apriori;
use App\Forecast\Backtest;
use App\Forecast\Engine;
use PHPUnit\Framework\TestCase;

class EngineTest extends TestCase
{
    private function history(int $weeks, float $base, float $amp = 0, array $stockout = []): array
    {
        $h = [];
        $d = new \DateTimeImmutable('2025-01-06');
        for ($i = 0; $i < $weeks; $i++) {
            $h[] = [
                'week_start' => $d->modify('+'.($i * 7).' days')->format('Y-m-d'),
                'demand' => $base + ($i % 2 === 0 ? $amp : -$amp), 'stockout_days' => $stockout[$i] ?? 0,
            ];
        }

        return $h;
    }

    private function drug(string $code, float $stock, array $history, array $extra = []): array
    {
        return $extra + [
            'drug_id' => $code, 'name' => strtoupper($code), 'unit' => 'tablet', 'stock_on_hand' => $stock, 'on_order' => 0,
            'lead_time_days' => 7, 'review_period_days' => 7, 'pack_size' => 10, 'history' => $history,
        ];
    }

    public function test_short_history_is_flagged_not_predicted(): void
    {
        $p = Engine::predictDrug($this->drug('a', 100, $this->history(5, 50)), 14, 0.95);
        $this->assertSame('insufficient_data', $p['status']);
        $this->assertSame('tinjau_data', $p['risk']);
        $this->assertNull($p['recommendation']);
    }

    public function test_empty_stock_with_demand_is_high_risk(): void
    {
        $p = Engine::predictDrug($this->drug('a', 0, $this->history(30, 70, 5)), 14, 0.95);
        $this->assertSame('ok', $p['status']);
        $this->assertSame('tinggi', $p['risk']);
        $this->assertSame(1.0, $p['stockout_probability']);
        $this->assertSame(0.0, $p['days_to_stockout']);
        $this->assertTrue($p['recommendation']['should_reorder']);
    }

    public function test_ample_stock_is_low_risk_and_no_order(): void
    {
        $p = Engine::predictDrug($this->drug('a', 5000, $this->history(30, 70, 5)), 14, 0.95);
        $this->assertSame('rendah', $p['risk']);
        $this->assertFalse($p['recommendation']['should_reorder']);
        $this->assertSame(0.0, $p['recommendation']['order_quantity']);
        $this->assertTrue($p['days_to_stockout_beyond_cap']);
    }

    public function test_order_quantity_is_pack_multiple_and_reaches_target(): void
    {
        $p = Engine::predictDrug($this->drug('a', 30, $this->history(40, 100, 10), ['pack_size' => 50]), 14, 0.95);
        $r = $p['recommendation'];
        $this->assertTrue($r['should_reorder']);
        $this->assertSame(0.0, fmod($r['order_quantity'], 50));
        $this->assertTrue(30 + $r['order_quantity'] >= $r['order_up_to'] - 1e-6);
    }

    public function test_on_order_reduces_suggested_quantity(): void
    {
        $h = $this->history(40, 100, 10);
        $a = Engine::predictDrug($this->drug('a', 30, $h), 14, 0.95)['recommendation']['order_quantity'];
        $b = Engine::predictDrug($this->drug('a', 30, $h, ['on_order' => 300, 'on_order_in_horizon' => 300]), 14, 0.95)['recommendation']['order_quantity'];
        $this->assertTrue($b < $a);
    }

    public function test_stockout_weeks_are_corrected_upward(): void
    {
        $plain = Engine::cleanSeries($this->history(10, 70));
        $with = Engine::cleanSeries($this->history(10, 70, 0, [9 => 3]));
        $this->assertTrue($with['y'][9] > $plain['y'][9]);
        $this->assertCount(1, $with['notes']);
    }

    public function test_missing_weeks_are_filled_with_zero(): void
    {
        $h = $this->history(10, 70);
        unset($h[4]);
        $s = Engine::cleanSeries(array_values($h));
        $this->assertCount(10, $s['y']);
        $this->assertSame(0.0, $s['y'][4]);
    }

    public function test_predictions_sorted_by_risk_and_summarised(): void
    {
        $r = Engine::predict([
            $this->drug('safe', 9000, $this->history(30, 70, 5)),
            $this->drug('new', 10, $this->history(3, 70)),
            $this->drug('out', 0, $this->history(30, 70, 5)),
        ], ['horizon_days' => 14, 'service_level' => 0.95]);
        $this->assertSame(['out', 'safe', 'new'], array_column($r['predictions'], 'drug_id'));
        $this->assertSame(3, $r['summary']['total_drugs']);
        $this->assertSame(1, $r['summary']['by_risk']['tinggi']);
        $this->assertSame(1, $r['summary']['by_risk']['tinjau_data']);
        $this->assertSame(14, $r['meta']['horizon_days']);
    }

    public function test_higher_service_level_gives_larger_target(): void
    {
        $h = [];
        mt_srand(7);
        $d = new \DateTimeImmutable('2025-01-06');
        for ($i = 0; $i < 52; $i++) {
            $h[] = ['week_start' => $d->modify('+'.($i * 7).' days')->format('Y-m-d'), 'demand' => 100 + mt_rand(-30, 30), 'stockout_days' => 0];
        }
        $lo = Engine::predictDrug($this->drug('a', 0, $h), 14, 0.80)['recommendation']['order_up_to'];
        $hi = Engine::predictDrug($this->drug('a', 0, $h), 14, 0.98)['recommendation']['order_up_to'];
        $this->assertTrue($hi > $lo);
    }

    public function test_quantile_interpolates(): void
    {
        $this->assertSame(2.5, Engine::quantile([1, 2, 3, 4], 0.5));
        $this->assertSame(1.0, Engine::quantile([1, 2, 3, 4], 0.0));
        $this->assertSame(0.0, Engine::quantile([], 0.5));
    }

    public function test_apriori_finds_pair_rule_with_lift(): void
    {
        $tx = [];
        for ($i = 0; $i < 100; $i++) {
            $tx[] = $i < 40 ? ['a', 'b'] : ($i < 70 ? ['c'] : ['d']);
        }
        $r = Apriori::run($tx, ['a' => 'A', 'b' => 'B'], 0.05, 0.5);
        $this->assertSame(100, $r['n_transactions']);
        $top = $r['rules'][0];
        $this->assertSame(1.0, $top['confidence']);
        $this->assertTrue($top['lift'] > 2);
        $this->assertStringContainsString('periksa stok', $top['text']);
    }

    public function test_apriori_empty_input(): void
    {
        $this->assertSame([], Apriori::run([])['rules']);
    }

    public function test_backtest_skips_short_history_and_reports_curve(): void
    {
        mt_srand(3);
        $h = [];
        $d = new \DateTimeImmutable('2025-01-06');
        for ($i = 0; $i < 60; $i++) {
            $h[] = ['week_start' => $d->modify('+'.($i * 7).' days')->format('Y-m-d'), 'demand' => 100 + mt_rand(-25, 25), 'stockout_days' => 0];
        }
        $r = Backtest::run([
            $this->drug('long', 0, $h), $this->drug('short', 0, $this->history(10, 50)),
        ], 0.95);
        $this->assertCount(1, $r['per_drug']);
        $this->assertCount(1, $r['skipped']);
        $curve = $r['matched']['curve'];
        // makin tinggi tingkat layanan: persediaan naik, hari kosong turun
        $this->assertTrue($curve[count($curve) - 1]['cover_weeks'] > $curve[0]['cover_weeks']);
        $this->assertTrue($curve[count($curve) - 1]['stockout_days'] < $curve[0]['stockout_days']);
        $this->assertSame(4, count($r['indicators']));
    }
}
