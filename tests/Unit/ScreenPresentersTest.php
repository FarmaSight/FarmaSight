<?php

namespace Tests\Unit;

use App\Support\CuacaPresenter;
use App\Support\KeterkaitanPresenter;
use App\Support\PemesananPresenter;
use App\Support\PrediksiPresenter;
use App\Support\SimulasiPresenter;
use PHPUnit\Framework\TestCase;

class ScreenPresentersTest extends TestCase
{
    private function fx(string $name): array
    {
        return json_decode(file_get_contents(__DIR__."/../Fixtures/{$name}.json"), true);
    }

    public function test_prediksi_rows_and_kpis(): void
    {
        $r = $this->fx('predictions');
        $out = PrediksiPresenter::make($r, ['paracetamol-500' => 572]);

        $this->assertCount(count($r['predictions']), $out['rows']);
        $this->assertSame(572.0, $out['rows'][0]['stock']);
        $this->assertSame('14 hari', $out['kpis'][2]['value']);
        $short = array_values(array_filter($out['rows'], fn ($x) => $x['status'] === 'insufficient_data'))[0];
        $this->assertSame('Data belum cukup', $short['daysText']);
        $this->assertNull($short['probability']);
        $this->assertSame('Tinjau data', $short['riskLabel']);
    }

    public function test_pemesanan_chart_and_suggestion(): void
    {
        $r = $this->fx('predictions');
        $hist = [300, 320, 340, 310, 360, 380, 400, 420];
        $out = PemesananPresenter::make($r, 'paracetamol-500', $hist, ['stock' => 572.0, 'onOrder' => 0.0, 'packSize' => 100], []);

        $this->assertCount(8, $out['chart']['history']);
        $this->assertSame('M-1', $out['chart']['history'][7]['label']);
        $this->assertCount(4, $out['chart']['projection']);
        $this->assertSame(1500, $out['suggestion']['orderQuantity']);
        $this->assertSame(90, $out['suggestion']['probability']);
        $marked = array_filter($out['chart']['projection'], fn ($p) => $p['stockout']);
        $this->assertCount(1, $marked);          // tepat satu minggu ditandai sebagai perkiraan habis
        $this->assertCount(3, $out['reasons']);
    }

    public function test_pemesanan_unknown_drug_and_insufficient_data(): void
    {
        $r = $this->fx('predictions');
        $drug = ['stock' => 10.0, 'onOrder' => 0.0, 'packSize' => 1];

        $this->assertNull(PemesananPresenter::make($r, 'tidak-ada', [], $drug, []));
        $out = PemesananPresenter::make($r, 'new-drug-e', [], $drug, []);
        $this->assertSame('insufficient_data', $out['status']);
        $this->assertNull($out['suggestion']);
        $this->assertNull($out['chart']);
    }

    public function test_keterkaitan_rules_use_names_and_stock_info(): void
    {
        $a = $this->fx('associations');
        $names = ['amoxicillin-500' => 'Amoksisilin 500 mg', 'paracetamol-500' => 'Parasetamol 500 mg'];
        $info = ['paracetamol-500' => ['risk' => 'tinggi', 'stock' => 572.0, 'unit' => 'tablet']];
        $out = KeterkaitanPresenter::make($a, $names, $info);

        $this->assertCount(6, $out['rules']);
        $this->assertStringStartsWith('Jika ', $out['rules'][0]['ifText']);
        $this->assertSame(true, $out['totalRules'] >= 6);
        $para = array_values(array_filter($out['rules'], fn ($r) => $r['target']['drugId'] === 'paracetamol-500'));
        if ($para) {
            $this->assertSame('Tinggi', $para[0]['target']['riskLabel']);
            $this->assertSame('Periksa stok Parasetamol 500 mg', $para[0]['checkText']);
        }
        $this->assertSame(true, $out['rules'][0]['confidence'] >= 40);
    }

    public function test_simulasi_without_and_with_backtest(): void
    {
        $none = SimulasiPresenter::make(null);
        $this->assertSame(false, $none['hasRun']);
        $this->assertCount(5, $none['rows']);
        $this->assertNull($none['rows'][0]['result']);          // belum diuji -> tidak ada angka
        $this->assertNull($none['matched']);

        $with = SimulasiPresenter::make($this->fx('backtest'));
        $this->assertSame(true, $with['hasRun']);
        $this->assertSame(true, $with['rows'][0]['result'] !== null);
        $this->assertNull($with['rows'][4]['result']);          // waktu menyusun permintaan: hanya uji dengan petugas
        $this->assertCount(4, $with['targets']);
        $m = $with['matched'];                                  // perbandingan pada persediaan yang sama
        $this->assertCount(7, $m['curve']);
        $this->assertSame(true, $m['stockoutReduction'] !== null && $m['inventoryReduction'] !== null);
        $this->assertSame(true, $m['curve'][0]['cover'] <= $m['curve'][6]['cover']);
        $this->assertStringContainsString('titik operasi', $m['note']);
    }

    public function test_cuaca_lists_only_notable_weather_effects(): void
    {
        $r = $this->fx('predictions');
        $out = CuacaPresenter::make($r);

        $this->assertSame(true, $out['weatherUsed']);
        $this->assertSame(true, count($out['affected']) <= 4);
        foreach ($out['affected'] as $a) {
            $this->assertSame(true, abs($a['effectPct']) >= 2.0);
        }
        $abs = array_map(fn ($a) => abs($a['effectPct']), $out['affected']);
        $sorted = $abs;
        rsort($sorted);
        $this->assertSame($sorted, $abs);                         // urut dari pengaruh terbesar
    }

    public function test_cuaca_threshold_and_sorting_with_notable_effects(): void
    {
        $mk = fn ($id, $v) => ['drug_id' => $id, 'name' => strtoupper($id), 'risk' => 'tinggi',
            'reasons' => [['key' => 'sinyal_cuaca', 'value' => $v]]];
        $r = ['meta' => ['weather_used' => true], 'predictions' => [$mk('a', 12.3), $mk('b', -25.0), $mk('c', 1.5), $mk('d', null)]];

        $out = CuacaPresenter::make($r);

        $this->assertSame(['b', 'a'], array_column($out['affected'], 'drugId'));   // c (<2%) dan d (null) disaring
        $this->assertSame(-25.0, $out['affected'][0]['effectPct']);
    }
}
