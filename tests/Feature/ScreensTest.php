<?php

namespace Tests\Feature;

use App\Models\Drug;
use App\Models\OrderDecision;
use App\Models\PredictionRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScreensTest extends TestCase
{
    use RefreshDatabase;

    private function seedRun(): User
    {
        $result = json_decode(file_get_contents(base_path('tests/Fixtures/predictions.json')), true);
        PredictionRun::create(['horizon_days' => 14, 'drug_count' => 15, 'result' => $result, 'data_version' => 1]);
        Drug::create(['code' => 'paracetamol-500', 'name' => 'Parasetamol 500 mg', 'unit' => 'tablet',
            'stock_on_hand' => 572, 'pack_size' => 100]);

        return User::factory()->create();
    }

    public function test_every_screen_requires_login(): void
    {
        foreach (['prediksi', 'cuaca', 'pemesanan', 'keterkaitan', 'simulasi'] as $p) {
            $this->get("/{$p}")->assertRedirect('/login');
        }
    }

    public function test_prediksi_lists_all_drugs(): void
    {
        $this->actingAs($this->seedRun())->get('/prediksi')
            ->assertInertia(fn (Assert $p) => $p->component('Prediksi')->has('rows', 15)->has('kpis', 3));
    }

    public function test_pemesanan_defaults_to_top_risk_drug(): void
    {
        $this->actingAs($this->seedRun())->get('/pemesanan')->assertRedirect('/pemesanan?obat=paracetamol-500');
        $this->get('/pemesanan?obat=paracetamol-500')->assertInertia(fn (Assert $p) => $p
            ->component('Pemesanan')->where('drug.name', 'Parasetamol 500 mg')->has('chart.projection', 4));
    }

    public function test_approve_records_the_suggested_quantity_from_the_server(): void
    {
        $this->actingAs($this->seedRun())
            ->post('/pemesanan/paracetamol-500/keputusan', ['action' => 'approved', 'final_quantity' => 1])
            ->assertRedirect('/pemesanan?obat=paracetamol-500');

        $d = OrderDecision::first();
        $this->assertSame('approved', $d->action);
        $this->assertSame(1500.0, $d->final_quantity);   // klien tidak bisa menyelundupkan jumlah lain
    }

    public function test_adjust_requires_reason_and_pack_multiple(): void
    {
        $u = $this->seedRun();
        $url = '/pemesanan/paracetamol-500/keputusan';

        $this->actingAs($u)->post($url, ['action' => 'adjusted', 'final_quantity' => 1000])->assertSessionHasErrors('reason');
        $this->post($url, ['action' => 'adjusted', 'final_quantity' => 1050, 'reason' => 'Anggaran terbatas'])
            ->assertSessionHasErrors('final_quantity');                 // bukan kelipatan 100
        $this->post($url, ['action' => 'adjusted', 'final_quantity' => 1000, 'reason' => 'Anggaran terbatas'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1000.0, OrderDecision::first()->final_quantity);
    }

    public function test_dismiss_requires_reason(): void
    {
        $u = $this->seedRun();
        $this->actingAs($u)->post('/pemesanan/paracetamol-500/keputusan', ['action' => 'dismissed'])
            ->assertSessionHasErrors('reason');
        $this->post('/pemesanan/paracetamol-500/keputusan', ['action' => 'dismissed', 'reason' => 'Stok titipan datang'])
            ->assertSessionHasNoErrors();
        $this->assertNull(OrderDecision::first()->final_quantity);
    }

    public function test_simulasi_shows_proposal_targets_before_any_backtest(): void
    {
        $this->actingAs(User::factory()->create())->get('/simulasi')
            ->assertInertia(fn (Assert $p) => $p->component('Simulasi')->where('hasRun', false)->has('rows', 5));
    }
}
