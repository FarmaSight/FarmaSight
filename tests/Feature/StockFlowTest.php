<?php

namespace Tests\Feature;

use App\Models\Drug;
use App\Models\DrugBatch;
use App\Models\PrescriptionTransaction;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WeeklyUsage;
use App\Services\ImportService;
use App\Services\PredictionService;
use App\Services\PurchaseOrderService;
use App\Services\StockException;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockFlowTest extends TestCase
{
    use RefreshDatabase;

    private function drug(array $o = []): Drug
    {
        return Drug::create($o + ['code' => 'para', 'name' => 'Parasetamol', 'unit' => 'tablet', 'pack_size' => 10, 'lead_time_days' => 7, 'review_period_days' => 7]);
    }

    public function test_dispense_uses_fefo_and_updates_stock_and_usage(): void
    {
        $s = app(StockService::class);
        $d = $this->drug();
        $today = now()->toDateString();
        $s->receive($d, 100, $today, 'LATE', now()->addYear()->toDateString());
        $s->receive($d, 50, $today, 'EARLY', now()->addMonths(2)->toDateString());

        $s->dispense([['drug' => $d, 'quantity' => 70]], $today);

        $this->assertEquals(80, $d->fresh()->stock_on_hand);
        $this->assertEquals(0, DrugBatch::where('batch_no', 'EARLY')->value('qty_remaining'));
        $this->assertEquals(80, DrugBatch::where('batch_no', 'LATE')->value('qty_remaining'));
        $this->assertEquals(70, WeeklyUsage::where('drug_id', $d->id)->value('demand'));
        $this->assertSame(1, PrescriptionTransaction::count());
    }

    public function test_dispense_more_than_available_is_rejected_atomically(): void
    {
        $s = app(StockService::class);
        $a = $this->drug();
        $b = $this->drug(['code' => 'ors', 'name' => 'Oralit']);
        $s->receive($a, 100, now()->toDateString());
        $s->receive($b, 5, now()->toDateString());

        $this->expectException(StockException::class);
        try {
            $s->dispense([['drug' => $a, 'quantity' => 10], ['drug' => $b, 'quantity' => 6]], now()->toDateString());
        } finally {
            $this->assertEquals(100, $a->fresh()->stock_on_hand);   // tidak ada yang berkurang
            $this->assertSame(0, PrescriptionTransaction::count());
        }
    }

    public function test_expired_batches_are_not_dispensed(): void
    {
        $s = app(StockService::class);
        $d = $this->drug();
        $s->receive($d, 100, now()->subYear()->toDateString(), 'OLD', now()->subDay()->toDateString());
        $this->expectException(StockException::class);
        $s->dispense([['drug' => $d, 'quantity' => 1]], now()->toDateString());
    }

    public function test_external_ref_makes_repeat_dispense_idempotent(): void
    {
        $s = app(StockService::class);
        $d = $this->drug();
        $s->receive($d, 100, now()->toDateString());
        $g1 = $s->dispense([['drug' => $d, 'quantity' => 10]], now()->toDateString(), null, 'api', 'RX-1');
        $g2 = $s->dispense([['drug' => $d, 'quantity' => 10]], now()->toDateString(), null, 'api', 'RX-1');
        $this->assertSame($g1, $g2);
        $this->assertEquals(90, $d->fresh()->stock_on_hand);
    }

    public function test_void_restores_stock_usage_and_prescription(): void
    {
        $s = app(StockService::class);
        $d = $this->drug();
        $s->receive($d, 100, now()->toDateString());
        $g = $s->dispense([['drug' => $d, 'quantity' => 30]], now()->toDateString());
        $s->void($g);

        $this->assertEquals(100, $d->fresh()->stock_on_hand);
        $this->assertEquals(0, WeeklyUsage::where('drug_id', $d->id)->value('demand'));
        $this->assertSame(0, PrescriptionTransaction::count());
        $this->assertNotNull(StockMovement::where('group_id', $g)->first()->voided_at);
        $this->expectException(StockException::class);
        $s->void($g);
    }

    public function test_opname_adjusts_up_and_down_without_counting_as_usage(): void
    {
        $s = app(StockService::class);
        $d = $this->drug();
        $s->receive($d, 100, now()->toDateString(), 'B1', now()->addYear()->toDateString());
        $s->setTotal($d, 80, now()->toDateString(), 'hilang');
        $this->assertEquals(80, $d->fresh()->stock_on_hand);
        $s->setTotal($d, 95, now()->toDateString(), 'ketemu');
        $this->assertEquals(95, $d->fresh()->stock_on_hand);
        $this->assertSame(0, WeeklyUsage::count());
    }

    public function test_purchase_order_flow_updates_on_order_and_stock(): void
    {
        $po = app(PurchaseOrderService::class);
        $d = $this->drug();
        $order = $po->create($d, 200, now()->toDateString());
        $this->assertEquals(200, $d->fresh()->on_order);

        $po->receive($order, 120, now()->toDateString(), 'B9', now()->addYear()->toDateString());
        $d->refresh();
        $this->assertEquals(120, $d->stock_on_hand);
        $this->assertEquals(80, $d->on_order);
        $this->assertSame('ordered', $order->fresh()->status);

        $po->receive($order->fresh(), 80, now()->toDateString(), 'B10', null);
        $this->assertSame('received', $order->fresh()->status);
        $this->assertEquals(0, $d->fresh()->on_order);
    }

    public function test_csv_import_is_all_or_nothing(): void
    {
        $imp = app(ImportService::class);
        $bad = $imp->import('obat', "kode,nama\nA,Satu\nB,\n");
        $this->assertFalse($bad['ok']);
        $this->assertSame(0, Drug::count());

        $ok = $imp->import('obat', "kode,nama,satuan,kemasan\nA,Satu,tablet,10\nB,Dua,sachet,5\n");
        $this->assertTrue($ok['ok']);
        $this->assertSame(2, Drug::count());

        $stok = $imp->import('stok', "kode,jumlah,no_batch,kedaluwarsa\nA,100,X1,2030-01-31\n");
        $this->assertTrue($stok['ok']);
        $this->assertEquals(100, Drug::where('code', 'A')->value('stock_on_hand'));
        $this->assertFalse($imp->import('stok', "kode,jumlah\nZZZ,5\n")['ok']);   // kode tak terdaftar
    }

    public function test_usage_import_then_prediction_runs(): void
    {
        $d = $this->drug();
        app(StockService::class)->receive($d, 10, now()->toDateString());
        $rows = "kode,tanggal,jumlah\n";
        for ($i = 2; $i <= 30; $i++) {
            $rows .= 'para,'.now()->startOfWeek()->subWeeks($i)->toDateString().','.(80 + $i % 5)."\n";
        }
        $this->assertTrue(app(ImportService::class)->import('pemakaian', $rows)['ok']);

        $run = app(PredictionService::class)->current();
        $this->assertNotNull($run);
        $p = $run->result['predictions'][0];
        $this->assertSame('ok', $p['status']);
        $this->assertSame('tinggi', $p['risk']);   // stok 10 vs kebutuhan ±80/minggu

        // data berubah -> prediksi dihitung ulang otomatis
        app(StockService::class)->receive($d, 5000, now()->toDateString());
        $again = app(PredictionService::class)->current();
        $this->assertSame('rendah', $again->result['predictions'][0]['risk']);
    }

    public function test_api_requires_token_and_records_dispense(): void
    {
        $d = $this->drug();
        app(StockService::class)->receive($d, 100, now()->toDateString());

        $this->postJson('/api/v1/stock/dispenses', [])->assertStatus(401);

        [, $plain] = \App\Models\ApiToken::issue('uji', null);
        $h = ['Authorization' => "Bearer $plain"];
        $this->postJson('/api/v1/stock/dispenses', ['external_ref' => 'R1', 'items' => [['code' => 'para', 'quantity' => 25]]], $h)->assertStatus(201);
        $this->postJson('/api/v1/stock/dispenses', ['external_ref' => 'R1', 'items' => [['code' => 'para', 'quantity' => 25]]], $h)->assertStatus(201);
        $this->assertEquals(75, $d->fresh()->stock_on_hand);
        $this->postJson('/api/v1/stock/dispenses', ['items' => [['code' => 'para', 'quantity' => 999]]], $h)->assertStatus(422);
        $this->getJson('/api/v1/drugs', $h)->assertOk()->assertJsonPath('data.0.stock_on_hand', 75);
    }

    public function test_web_pages_require_login_and_admin_pages_require_admin(): void
    {
        $this->get('/obat')->assertRedirect('/login');

        $staff = new User();
        $staff->forceFill(['name' => 'P', 'email' => 'p@x.id', 'password' => bcrypt('rahasia123'), 'role' => 'petugas', 'active' => true])->save();
        $this->actingAs($staff)->get('/obat')->assertOk();
        $this->actingAs($staff)->get('/impor')->assertForbidden();
        $this->actingAs($staff)->get('/pengaturan')->assertForbidden();

        $admin = new User();
        $admin->forceFill(['name' => 'A', 'email' => 'a@x.id', 'password' => bcrypt('rahasia123'), 'role' => 'admin', 'active' => true])->save();
        $this->actingAs($admin)->get('/impor')->assertOk();
        $this->actingAs($admin)->get('/ringkasan')->assertOk();
    }

    public function test_staff_can_record_dispense_through_the_form(): void
    {
        $d = $this->drug();
        app(StockService::class)->receive($d, 100, now()->toDateString());
        $u = new User();
        $u->forceFill(['name' => 'P', 'email' => 'p@x.id', 'password' => bcrypt('rahasia123'), 'role' => 'petugas', 'active' => true])->save();

        $this->actingAs($u)->post('/stok/pemakaian', [
            'date' => now()->toDateString(), 'lines' => [['drug' => 'para', 'quantity' => 40]],
        ])->assertRedirect('/stok/pemakaian');
        $this->assertEquals(60, $d->fresh()->stock_on_hand);

        $this->actingAs($u)->post('/stok/pemakaian', [
            'date' => now()->toDateString(), 'lines' => [['drug' => 'para', 'quantity' => 400]],
        ])->assertSessionHasErrors('lines');
        $this->assertEquals(60, $d->fresh()->stock_on_hand);
    }
}
