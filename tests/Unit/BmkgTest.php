<?php

namespace Tests\Unit;

use App\Support\Bmkg;
use App\Support\BmkgPresenter;
use PHPUnit\Framework\TestCase;

class BmkgTest extends TestCase
{
    private const RULES = ['watch_mm' => 20, 'alert_mm' => 50];

    /** Respons ASLI BMKG (contoh resmi infoBMKG/data-cuaca). */
    private function raw(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../Fixtures/bmkg_sample.json'), true);
    }

    /** Ubah satu langkah dari respons asli untuk mensimulasikan cuaca ekstrem (ditandai jelas sebagai modifikasi tes). */
    private function withStep(array $raw, int $day, int $step, array $patch): array
    {
        $raw['data'][0]['cuaca'][$day][$step] = array_merge($raw['data'][0]['cuaca'][$day][$step], $patch);

        return $raw;
    }

    public function test_normalizes_real_response(): void
    {
        $n = Bmkg::normalize($this->raw());

        $this->assertSame('Gambir', $n['location']['desa']);
        $this->assertSame('31.71.01.1001', $n['location']['adm4']);
        $this->assertCount(3, $n['days']);
        $this->assertSame([3, 8, 8], array_column($n['days'], 'entries'));
        $this->assertSame([true, false, false], array_column($n['days'], 'partial'));   // hari berjalan hanya sebagian
        $this->assertSame(true, $n['hasRainField']);
        $this->assertSame('2025-10-12T00:00:00', $n['analysisDate']);
    }

    public function test_daily_rain_matches_raw_sums_and_picks_worst_weather(): void
    {
        $raw = $this->raw();
        $n = Bmkg::normalize($raw);

        foreach ($raw['data'][0]['cuaca'] as $i => $day) {
            $this->assertSame(round(array_sum(array_column($day, 'tp')), 1), $n['days'][$i]['rainMm']);
        }
        $this->assertSame('Hujan Ringan', $n['days'][1]['worstDesc']);
        $this->assertSame(2, $n['days'][1]['severity']);
        $this->assertSame(true, $n['days'][1]['tempMin'] <= $n['days'][1]['tempMax']);
    }

    public function test_light_rain_does_not_trigger(): void
    {
        $e = Bmkg::evaluate(Bmkg::normalize($this->raw()), self::RULES);

        $this->assertSame('none', $e['level']);
        $this->assertSame([], $e['triggers']);
    }

    public function test_moderate_rain_by_mm_triggers_watch(): void
    {
        $raw = $this->withStep($this->raw(), 1, 3, ['tp' => 22.0]);
        $e = Bmkg::evaluate(Bmkg::normalize($raw), self::RULES);

        $this->assertSame('watch', $e['level']);
        $this->assertSame('2025-10-13', $e['triggers'][0]['date']);
        $this->assertSame('Perlu ditinjau', $e['levelLabel']);
    }

    public function test_heavy_rain_triggers_alert_and_sorts_first(): void
    {
        $raw = $this->withStep($this->raw(), 1, 3, ['tp' => 22.0]);                       // hari ke-2: watch
        $raw = $this->withStep($raw, 2, 4, ['tp' => 55.0, 'weather_desc' => 'Hujan Lebat']); // hari ke-3: alert
        $e = Bmkg::evaluate(Bmkg::normalize($raw), self::RULES);

        $this->assertSame('alert', $e['level']);
        $this->assertSame('2025-10-14', $e['triggers'][0]['date']);     // alert diurutkan lebih dulu
        $this->assertSame('watch', $e['triggers'][1]['level']);
        $this->assertSame('Prioritas tinggi', $e['levelLabel']);
    }

    public function test_description_alone_triggers_when_rain_field_is_missing(): void
    {
        $raw = $this->raw();
        foreach ($raw['data'][0]['cuaca'] as $d => $day) {
            foreach ($day as $s => $step) {
                unset($raw['data'][0]['cuaca'][$d][$s]['tp']);               // `tp` tidak terdokumentasi: harus opsional
            }
        }
        $raw = $this->withStep($raw, 2, 1, ['weather_desc' => 'Hujan Lebat']);
        $n = Bmkg::normalize($raw);
        $e = Bmkg::evaluate($n, self::RULES);

        $this->assertSame(false, $n['hasRainField']);
        $this->assertNull($n['days'][2]['rainMm']);
        $this->assertSame('alert', $e['level']);
        $this->assertSame(false, $e['hasRainField']);
    }

    public function test_thunder_is_watch_not_alert(): void
    {
        $e = Bmkg::evaluate(Bmkg::normalize($this->withStep($this->raw(), 1, 2, ['weather_desc' => 'Hujan Petir'])), self::RULES);

        $this->assertSame('watch', $e['level']);
    }

    public function test_severity_keywords(): void
    {
        $this->assertSame([0, 0, 2, 3, 4, 5, 1], array_map([Bmkg::class, 'severity'],
            ['Cerah', 'Berawan', 'Hujan Ringan', 'Hujan Sedang', 'Hujan Lebat', 'Hujan Petir', 'Berkabut']));
    }

    public function test_invalid_responses_are_rejected(): void
    {
        $caught = 0;
        foreach ([[], ['lokasi' => [], 'data' => []], ['data' => [['cuaca' => [[]]]]]] as $bad) {
            try {
                Bmkg::normalize($bad);
            } catch (\UnexpectedValueException) {
                $caught++;
            }
        }
        $this->assertSame(3, $caught);
    }

    public function test_adm4_validation(): void
    {
        $this->assertSame(true, Bmkg::validAdm4('11.73.03.2014'));
        $this->assertSame(false, Bmkg::validAdm4('11.73.03'));
        $this->assertSame(false, Bmkg::validAdm4('11.73.03.20145'));
        $this->assertSame(false, Bmkg::validAdm4('abc'));
        $this->assertSame(false, Bmkg::validAdm4(null));
    }

    public function test_related_drugs_filtered_by_watchlist_and_sorted_by_risk(): void
    {
        $pred = json_decode(file_get_contents(__DIR__.'/../Fixtures/predictions.json'), true);
        $rel = Bmkg::related($pred, ['ors', 'paracetamol-500', 'ctm-4'], ['ors' => 100.0]);

        $this->assertCount(3, $rel);
        $ranks = array_map(fn ($r) => ['tinggi' => 0, 'sedang' => 1, 'pantau' => 2, 'rendah' => 3][$r['risk']], $rel);
        $sorted = $ranks;
        sort($sorted);
        $this->assertSame($sorted, $ranks);
        $this->assertSame(true, in_array('ors', array_column($rel, 'drugId'), true));
        $this->assertSame([], Bmkg::related($pred, [], []));
    }

    public function test_presenter_not_connected_fresh_and_stale(): void
    {
        $pred = json_decode(file_get_contents(__DIR__.'/../Fixtures/predictions.json'), true);
        $summary = Bmkg::normalize($this->raw());
        $row = ['summary' => $summary, 'fetched_at' => '2026-10-30T02:00:00+00:00'];
        $make = fn ($r, $now) => BmkgPresenter::make($r, $pred, self::RULES, ['ors'], [], new \DateTimeImmutable($now), 12);

        $none = $make(null, '2026-10-30T03:00:00+00:00');
        $this->assertSame(false, $none['connected']);
        $this->assertNull($none['trigger']);
        $this->assertSame('BMKG', $none['source']['name']);                // atribusi wajib selalu ada

        $fresh = $make($row, '2026-10-30T10:00:00+00:00');
        $this->assertSame(true, $fresh['connected']);
        $this->assertSame(false, $fresh['stale']);
        $this->assertSame('none', $fresh['trigger']['level']);

        $this->assertSame(true, $make($row, '2026-10-30T15:00:00+00:00')['stale']);   // > 12 jam
    }

    public function test_presenter_reevaluates_with_current_rules(): void
    {
        $pred = ['predictions' => []];
        $n = Bmkg::normalize($this->withStep($this->raw(), 1, 3, ['tp' => 22.0]));
        $row = ['summary' => $n, 'fetched_at' => '2026-10-30T02:00:00+00:00'];
        $now = new \DateTimeImmutable('2026-10-30T03:00:00+00:00');

        $this->assertSame('watch', BmkgPresenter::make($row, $pred, ['watch_mm' => 20, 'alert_mm' => 50], [], [], $now)['trigger']['level']);
        $this->assertSame('none', BmkgPresenter::make($row, $pred, ['watch_mm' => 40, 'alert_mm' => 80], [], [], $now)['trigger']['level']);
    }
}
