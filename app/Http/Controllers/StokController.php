<?php

namespace App\Http\Controllers;

use App\Models\Drug;
use App\Models\DrugBatch;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Services\StockException;
use App\Services\StockService;
use App\Support\Shell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StokController extends Controller
{
    private function options(): array
    {
        return Drug::where('active', true)->orderBy('name')->get(['id', 'code', 'name', 'unit', 'stock_on_hand'])
            ->map(fn ($d) => ['id' => $d->id, 'code' => $d->code, 'name' => $d->name, 'unit' => $d->unit, 'stock' => $d->stock_on_hand])->all();
    }

    public function terimaForm(Request $request): Response
    {
        $po = $request->query('pesanan') ? PurchaseOrder::with('drug')->where('status', 'ordered')->find($request->query('pesanan')) : null;
        $pre = $po?->drug?->code ?? (string) $request->query('obat', '');

        return Inertia::render('Stok/Terima', Shell::props() + [
            'drugs' => $this->options(), 'prefill' => $pre,
            'order' => $po ? ['id' => $po->id, 'remaining' => $po->quantity - $po->quantity_received, 'supplier' => $po->supplier] : null,
            'today' => now()->toDateString(),
        ]);
    }

    public function terima(Request $request, StockService $stock, \App\Services\PurchaseOrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'drug' => ['required', 'string'], 'quantity' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'date' => ['required', 'date', 'before_or_equal:today'], 'batch_no' => ['nullable', 'string', 'max:80'],
            'expiry' => ['nullable', 'date'], 'supplier' => ['nullable', 'string', 'max:120'], 'order_id' => ['nullable', 'integer'],
        ], ['date.before_or_equal' => 'Tanggal terima tidak boleh di masa depan.']);
        $drug = Drug::where('code', $data['drug'])->first() ?? throw ValidationException::withMessages(['drug' => 'Pilih obat dari daftar.']);

        try {
            if (! empty($data['order_id'])) {
                $po = PurchaseOrder::where('drug_id', $drug->id)->findOrFail($data['order_id']);
                $orders->receive($po, (float) $data['quantity'], $data['date'], $data['batch_no'] ?? null, $data['expiry'] ?? null, $request->user());
            } else {
                $stock->receive($drug, (float) $data['quantity'], $data['date'], $data['batch_no'] ?? null, $data['expiry'] ?? null,
                    $data['supplier'] ?? null, $request->user());
            }
        } catch (StockException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }

        return redirect()->route('obat.show', $drug)->with('success', 'Penerimaan tercatat: '.number_format((float) $data['quantity'], 0, ',', '.')." {$drug->unit} {$drug->name}.");
    }

    public function pemakaianForm(): Response
    {
        return Inertia::render('Stok/Pemakaian', Shell::props() + ['drugs' => $this->options(), 'today' => now()->toDateString()]);
    }

    public function pemakaian(Request $request, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:300'],
            'lines' => ['required', 'array', 'min:1', 'max:60'], 'lines.*.drug' => ['required', 'string'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000000'],
        ], [
            'lines.required' => 'Tambahkan minimal satu obat.', 'lines.*.drug.required' => 'Pilih obat.',
            'lines.*.quantity.required' => 'Isi jumlah.', 'lines.*.quantity.gt' => 'Jumlah harus lebih dari 0.',
            'date.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
        ]);
        $drugs = Drug::whereIn('code', array_column($data['lines'], 'drug'))->get()->keyBy('code');
        $lines = [];
        foreach ($data['lines'] as $i => $l) {
            $d = $drugs->get($l['drug']) ?? throw ValidationException::withMessages(["lines.$i.drug" => 'Obat tidak dikenal; pilih dari daftar.']);
            $lines[] = ['drug' => $d, 'quantity' => (float) $l['quantity']];
        }
        try {
            $stock->dispense($lines, $data['date'], $request->user(), 'web', null, $data['note'] ?? null);
        } catch (StockException $e) {
            throw ValidationException::withMessages(['lines' => $e->getMessage()]);
        }

        return redirect()->route('stok.pemakaian')->with('success', count($lines).' obat tercatat keluar. Stok dan prediksi sudah diperbarui.');
    }

    public function penyesuaianForm(Request $request): Response
    {
        $expired = DrugBatch::with('drug:id,code,name,unit')->where('qty_remaining', '>', 0)->whereNotNull('expiry_date')
            ->where('expiry_date', '<', now()->toDateString())->orderBy('expiry_date')->limit(100)->get()->map(fn ($b) => [
                'id' => $b->id, 'drug' => $b->drug->name, 'unit' => $b->drug->unit, 'batchNo' => $b->batch_no,
                'expiry' => $b->expiry_date->toDateString(), 'remaining' => $b->qty_remaining,
            ])->values();

        return Inertia::render('Stok/Penyesuaian', Shell::props() + [
            'drugs' => $this->options(), 'prefill' => (string) $request->query('obat', ''), 'expired' => $expired, 'today' => now()->toDateString(),
        ]);
    }

    public function penyesuaian(Request $request, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'drug' => ['required', 'string'], 'counted' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'date' => ['required', 'date', 'before_or_equal:today'], 'reason' => ['required', 'string', 'min:3', 'max:300'],
        ], ['reason.required' => 'Tulis alasan agar penyesuaian dapat ditelusuri.', 'reason.min' => 'Alasan terlalu singkat.']);
        $drug = Drug::where('code', $data['drug'])->first() ?? throw ValidationException::withMessages(['drug' => 'Pilih obat dari daftar.']);
        try {
            $rows = $stock->setTotal($drug, (float) $data['counted'], $data['date'], $data['reason'], $request->user());
        } catch (StockException $e) {
            throw ValidationException::withMessages(['counted' => $e->getMessage()]);
        }

        return redirect()->route('obat.show', $drug)->with('success', $rows === [] ? 'Saldo sudah sama dengan hasil hitung; tidak ada perubahan.' : 'Stok disesuaikan dengan hasil hitung fisik.');
    }

    public function hapusBuku(Request $request, DrugBatch $batch, StockService $stock): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        try {
            $stock->writeOff($batch, now()->toDateString(), $data['reason'] ?? null, $request->user());
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Batch dihapus-bukukan.');
    }

    public function riwayat(Request $request): Response
    {
        $f = [
            'obat' => (string) $request->query('obat', ''), 'jenis' => (string) $request->query('jenis', ''),
            'dari' => (string) $request->query('dari', ''), 'sampai' => (string) $request->query('sampai', ''),
        ];
        $page = StockMovement::with(['drug:id,code,name,unit', 'user:id,name'])
            ->when($f['obat'] !== '', fn ($q) => $q->whereHas('drug', fn ($d) => $d->where('code', $f['obat'])))
            ->when(isset(StockMovement::TYPE_LABEL[$f['jenis']]), fn ($q) => $q->where('type', $f['jenis']))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['dari']), fn ($q) => $q->where('occurred_on', '>=', $f['dari']))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['sampai']), fn ($q) => $q->where('occurred_on', '<=', $f['sampai']))
            ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(40)->withQueryString();

        return Inertia::render('Stok/Riwayat', Shell::props() + [
            'filters' => $f, 'drugs' => $this->options(), 'types' => StockMovement::TYPE_LABEL,
            'rows' => $page->getCollection()->map(fn ($m) => ObatController::movementRow($m))->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function batalkan(string $group, StockService $stock): RedirectResponse
    {
        try {
            $stock->void($group);
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Transaksi dibatalkan; stok dan pemakaian dikembalikan.');
    }
}
