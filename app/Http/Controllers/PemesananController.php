<?php

namespace App\Http\Controllers;

use App\Models\Drug;
use App\Models\OrderDecision;
use App\Services\PredictionService;
use App\Services\PurchaseOrderService;
use App\Models\WeeklyUsage;
use App\Support\PemesananPresenter;
use App\Support\Shell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PemesananController extends Controller
{
    public function show(Request $request, PredictionService $predictions): Response|RedirectResponse
    {
        $shell = Shell::props();
        $run = $predictions->current();
        $preds = $run?->result['predictions'] ?? [];
        if (! $preds) {
            return Inertia::render('Pemesanan', $shell + ['hasData' => false]);
        }

        $code = (string) $request->query('obat', '');
        if ($code === '') {   // default: obat berisiko tertinggi (layanan AI sudah mengurutkan)
            $first = collect($preds)->firstWhere('status', 'ok') ?? $preds[0];

            return redirect()->route('pemesanan', ['obat' => $first['drug_id']]);
        }

        $drug = Drug::where('code', $code)->firstOrFail();
        $decisions = OrderDecision::with('user')->where('drug_id', $drug->id)->latest('id')->limit(5)->get()
            ->map(fn (OrderDecision $d) => [
                'id' => $d->id, 'action' => $d->action, 'actionLabel' => OrderDecision::LABEL[$d->action] ?? $d->action,
                'suggested' => $d->suggested_quantity, 'final' => $d->final_quantity, 'reason' => $d->reason,
                'user' => $d->user?->name ?? 'Petugas', 'at' => $d->created_at->toIso8601String(),
            ])->all();

        $data = PemesananPresenter::make(
            $run->result, $code, WeeklyUsage::recentFor($code, 8),
            ['stock' => $drug->stock_on_hand, 'onOrder' => $drug->on_order, 'packSize' => $drug->pack_size],
            $decisions,
        );
        abort_if($data === null, 404);

        return Inertia::render('Pemesanan', $shell + $data + ['hasData' => true]);
    }

    /** Mencatat keputusan petugas. Sistem TIDAK memesan obat; ini hanya catatan keputusan. */
    public function store(Request $request, string $code, PredictionService $predictions, PurchaseOrderService $orders): RedirectResponse
    {
        $drug = Drug::where('code', $code)->firstOrFail();
        $run = $predictions->current() ?? abort(404);
        $pred = collect($run->result['predictions'] ?? [])->firstWhere('drug_id', $code);
        abort_unless($pred && ($pred['status'] ?? '') === 'ok', 404);

        $data = $request->validate([
            'action' => ['required', Rule::in(['approved', 'adjusted', 'dismissed'])],
            'final_quantity' => ['nullable', 'integer', 'min:0', 'max:10000000', 'required_if:action,adjusted'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500', 'required_if:action,adjusted,dismissed'],
            'record_order' => ['nullable', 'boolean'],
        ], [
            'final_quantity.required_if' => 'Isi jumlah pesan yang baru.',
            'final_quantity.integer' => 'Jumlah harus berupa bilangan bulat.',
            'reason.required_if' => 'Tulis alasan agar keputusan dapat ditelusuri.',
            'reason.min' => 'Alasan terlalu singkat.',
        ]);

        $suggested = (float) ($pred['recommendation']['order_quantity'] ?? 0);
        if ($data['action'] === 'approved' && $suggested <= 0) {
            throw ValidationException::withMessages(['action' => 'Belum ada saran pesan untuk disetujui.']);
        }
        $final = match ($data['action']) {
            'approved' => $suggested,
            'adjusted' => (float) $data['final_quantity'],
            'dismissed' => null,
        };
        if ($data['action'] === 'adjusted' && $drug->pack_size > 1 && fmod($final, $drug->pack_size) !== 0.0) {
            throw ValidationException::withMessages([
                'final_quantity' => "Jumlah harus kelipatan kemasan ({$drug->pack_size} {$drug->unit}).",
            ]);
        }

        $decision = OrderDecision::create([
            'prediction_run_id' => $run->id, 'drug_id' => $drug->id, 'user_id' => $request->user()->id,
            'action' => $data['action'], 'suggested_quantity' => $suggested, 'final_quantity' => $final,
            'reason' => $data['reason'] ?? null,
        ]);

        // Opsional: catat sebagai pesanan berjalan agar prediksi memperhitungkan barang yang akan tiba.
        // Ini hanya pencatatan; petugas tetap memesan ke pemasok di luar aplikasi.
        if ($request->boolean('record_order') && $final !== null && $final > 0) {
            $orders->create($drug, $final, now()->toDateString(), null, null, 'Dari keputusan #'.$decision->id, $request->user(), $decision->id);

            return redirect()->route('pesanan.index')->with('success', 'Keputusan dan pesanan tercatat. Catat penerimaan barang di sini saat tiba.');
        }

        return redirect()->route('pemesanan', ['obat' => $code])->with('success', 'Keputusan tercatat.');
    }
}
