<?php

namespace App\Http\Controllers;

use App\Models\Drug;
use App\Models\PurchaseOrder;
use App\Services\PurchaseOrderService;
use App\Services\StockException;
use App\Support\Shell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Pesanan ke pemasok yang SUDAH dilakukan petugas. Aplikasi hanya mencatat; tidak memesan ke pemasok. */
class PesananController extends Controller
{
    public function index(Request $request): Response
    {
        $map = fn (PurchaseOrder $o) => [
            'id' => $o->id, 'drug' => $o->drug->name, 'drugCode' => $o->drug->code, 'unit' => $o->drug->unit, 'quantity' => $o->quantity,
            'received' => $o->quantity_received, 'status' => $o->status, 'statusLabel' => PurchaseOrder::STATUS_LABEL[$o->status],
            'supplier' => $o->supplier, 'orderedOn' => $o->ordered_on->toDateString(), 'expectedOn' => $o->expected_on?->toDateString(),
            'late' => $o->status === 'ordered' && $o->expected_on && $o->expected_on->lt(now()->startOfDay()), 'note' => $o->note,
        ];

        return Inertia::render('Pesanan/Index', Shell::props() + [
            'open' => PurchaseOrder::with('drug')->where('status', 'ordered')->orderBy('expected_on')->get()->map($map)->values(),
            'recent' => PurchaseOrder::with('drug')->where('status', '!=', 'ordered')->orderByDesc('id')->limit(20)->get()->map($map)->values(),
            'drugs' => Drug::where('active', true)->orderBy('name')->get(['code', 'name', 'unit', 'pack_size'])->all(),
            'prefill' => ['drug' => (string) $request->query('obat', ''), 'quantity' => (string) $request->query('jumlah', '')],
            'today' => now()->toDateString(),
        ]);
    }

    public function store(Request $request, PurchaseOrderService $service): RedirectResponse
    {
        $data = $request->validate([
            'drug' => ['required', 'string'], 'quantity' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'ordered_on' => ['required', 'date', 'before_or_equal:today'], 'expected_on' => ['nullable', 'date', 'after_or_equal:ordered_on'],
            'supplier' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:300'],
        ]);
        $drug = Drug::where('code', $data['drug'])->first() ?? throw ValidationException::withMessages(['drug' => 'Pilih obat dari daftar.']);
        try {
            $service->create($drug, (float) $data['quantity'], $data['ordered_on'], $data['expected_on'] ?? null,
                $data['supplier'] ?? null, $data['note'] ?? null, $request->user());
        } catch (StockException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }

        return redirect()->route('pesanan.index')->with('success', 'Pesanan dicatat. Prediksi memperhitungkan barang yang sedang dipesan.');
    }

    public function cancel(PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        try {
            $service->cancel($order);
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pesanan dibatalkan.');
    }
}
