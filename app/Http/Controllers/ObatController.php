<?php

namespace App\Http\Controllers;

use App\Models\Drug;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\WeeklyUsage;
use App\Services\ExpiryService;
use App\Services\PredictionService;
use App\Support\Fmt;
use App\Support\Settings;
use App\Support\Shell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ObatController extends Controller
{
    public function index(Request $request, PredictionService $predictions): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'aktif');
        $risk = collect($predictions->latest()?->result['predictions'] ?? [])->keyBy('drug_id');

        $query = Drug::query()->with(['batches' => fn ($b) => $b->where('qty_remaining', '>', 0)->whereNotNull('expiry_date')->orderBy('expiry_date')])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")->orWhere('category', 'like', "%{$q}%")))
            ->when($status === 'aktif', fn ($w) => $w->where('active', true))
            ->when($status === 'nonaktif', fn ($w) => $w->where('active', false))
            ->orderBy('name');
        $page = $query->paginate(40)->withQueryString();
        $warn = Settings::expiryWarningDays();

        return Inertia::render('Obat/Index', Shell::props() + [
            'filters' => ['q' => $q, 'status' => $status],
            'rows' => $page->getCollection()->map(function (Drug $d) use ($risk, $warn) {
                $r = $risk->get($d->code);
                $exp = $d->batches->first()?->expiry_date?->toDateString();

                return [
                    'id' => $d->id, 'code' => $d->code, 'name' => $d->name, 'unit' => $d->unit, 'category' => $d->category,
                    'stock' => $d->stock_on_hand, 'onOrder' => $d->on_order, 'active' => $d->active, 'isDemo' => $d->is_demo,
                    'nearestExpiry' => $exp, 'expiryStatus' => ExpiryService::status($exp, $warn),
                    'risk' => $r['risk'] ?? null, 'riskLabel' => isset($r['risk']) ? Fmt::RISK_LABEL[$r['risk']] : null,
                ];
            })->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Obat/Form', Shell::props() + ['drug' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $drug = Drug::create($data + ['active' => true]);

        return redirect()->route('obat.show', $drug)->with('success', 'Obat ditambahkan. Lanjut isi stok awal lewat "Terima stok".');
    }

    public function edit(Drug $drug): Response
    {
        return Inertia::render('Obat/Form', Shell::props() + ['drug' => $drug->only([
            'id', 'code', 'name', 'unit', 'category', 'pack_size', 'lead_time_days', 'review_period_days', 'active',
        ])]);
    }

    public function update(Request $request, Drug $drug): RedirectResponse
    {
        $data = $this->validated($request, $drug);
        $drug->update($data + ['active' => $request->boolean('active', true)]);
        Settings::bump();

        return redirect()->route('obat.show', $drug)->with('success', 'Data obat diperbarui.');
    }

    public function show(Drug $drug, PredictionService $predictions): Response
    {
        $warn = Settings::expiryWarningDays();
        $pred = collect($predictions->latest()?->result['predictions'] ?? [])->firstWhere('drug_id', $drug->code);
        $batches = $drug->batches()->where('qty_remaining', '>', 0)->orderByRaw('expiry_date is null')->orderBy('expiry_date')->get();

        return Inertia::render('Obat/Show', Shell::props() + [
            'drug' => $drug->only(['id', 'code', 'name', 'unit', 'category', 'pack_size', 'lead_time_days', 'review_period_days', 'active'])
                + ['stock' => $drug->stock_on_hand, 'onOrder' => $drug->on_order],
            'batches' => $batches->map(fn ($b) => [
                'id' => $b->id, 'batchNo' => $b->batch_no, 'expiry' => $b->expiry_date?->toDateString(), 'remaining' => $b->qty_remaining,
                'received' => $b->qty_received, 'receivedOn' => $b->received_on->toDateString(), 'supplier' => $b->supplier,
                'status' => ExpiryService::status($b->expiry_date?->toDateString(), $warn),
            ])->values(),
            'movements' => StockMovement::with('user:id,name')->where('drug_id', $drug->id)->orderByDesc('id')->limit(30)->get()
                ->map(fn ($m) => $this->movementRow($m))->values(),
            'orders' => PurchaseOrder::where('drug_id', $drug->id)->where('status', 'ordered')->orderBy('expected_on')->get()->map(fn ($o) => [
                'id' => $o->id, 'remaining' => $o->quantity - $o->quantity_received, 'expectedOn' => $o->expected_on?->toDateString(), 'supplier' => $o->supplier,
            ])->values(),
            'usage' => array_map(fn ($v, $i) => ['label' => 'W'.($i + 1), 'value' => (int) round($v)],
                $u = WeeklyUsage::recentFor($drug->code, 12), array_keys($u)),
            'prediction' => $pred && ($pred['status'] ?? '') === 'ok' ? [
                'risk' => $pred['risk'], 'riskLabel' => Fmt::RISK_LABEL[$pred['risk']], 'daysText' => Fmt::daysText($pred),
                'probability' => Fmt::pct($pred), 'orderQuantity' => (int) round($pred['recommendation']['order_quantity'] ?? 0),
            ] : null,
        ]);
    }

    public static function movementRow(StockMovement $m): array
    {
        return [
            'id' => $m->id, 'group' => $m->group_id, 'type' => $m->type, 'typeLabel' => StockMovement::TYPE_LABEL[$m->type] ?? $m->type,
            'quantity' => $m->quantity, 'balanceAfter' => $m->balance_after, 'date' => $m->occurred_on->toDateString(),
            'note' => $m->note, 'source' => $m->source, 'user' => $m->user?->name, 'voided' => $m->voided_at !== null,
            'drug' => $m->relationLoaded('drug') ? ['code' => $m->drug?->code, 'name' => $m->drug?->name, 'unit' => $m->drug?->unit] : null,
            'at' => $m->created_at?->toIso8601String(),
        ];
    }

    private function validated(Request $request, ?Drug $drug): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('drugs', 'code')->ignore($drug?->id)],
            'name' => ['required', 'string', 'max:160'],
            'unit' => ['required', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:80'],
            'pack_size' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lead_time_days' => ['required', 'integer', 'min:1', 'max:365'],
            'review_period_days' => ['required', 'integer', 'min:1', 'max:365'],
        ], [
            'code.regex' => 'Kode hanya boleh huruf, angka, titik, minus, dan garis bawah (tanpa spasi).',
            'code.unique' => 'Kode ini sudah dipakai obat lain.',
        ]);
    }
}
