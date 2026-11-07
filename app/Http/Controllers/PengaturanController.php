<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\Drug;
use App\Models\WeatherForecast;
use App\Services\WeatherService;
use App\Support\Bmkg;
use App\Support\Settings;
use App\Support\Shell;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PengaturanController extends Controller
{
    public function show(Request $request): Response
    {
        $last = WeatherForecast::latest('id')->first();

        return Inertia::render('Pengaturan/Index', Shell::props() + [
            'settings' => [
                'facility_name' => Settings::facilityName(), 'bmkg_adm4' => (string) Settings::get('bmkg_adm4'),
                'bmkg_watch_mm' => Settings::rules()['watch_mm'], 'bmkg_alert_mm' => Settings::rules()['alert_mm'],
                'bmkg_watchlist' => implode(',', Settings::watchlist()), 'service_level' => (int) round(Settings::serviceLevel() * 100),
                'horizon_days' => Settings::horizonDays(), 'expiry_warning_days' => Settings::expiryWarningDays(),
            ],
            'drugCodes' => Drug::orderBy('code')->pluck('code')->all(),
            'bmkg' => [
                'lastFetch' => $last?->fetched_at?->toIso8601String(), 'lastLevel' => $last?->trigger_level,
                'location' => $last?->summary['location'] ?? null,
            ],
            'tokens' => ApiToken::orderByDesc('id')->get()->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'lastUsedAt' => $t->last_used_at?->toIso8601String(),
                'revoked' => $t->revoked_at !== null, 'createdAt' => $t->created_at->toIso8601String(),
            ])->values(),
            'newToken' => $request->session()->get('newToken'),
            'apiBase' => url('/api/v1'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'facility_name' => ['required', 'string', 'max:120'],
            'bmkg_adm4' => ['nullable', 'string', 'regex:/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/'],
            'bmkg_watch_mm' => ['required', 'numeric', 'min:1', 'max:500'],
            'bmkg_alert_mm' => ['required', 'numeric', 'gte:bmkg_watch_mm', 'max:1000'],
            'bmkg_watchlist' => ['nullable', 'string', 'max:2000'],
            'service_level' => ['required', 'integer', 'min:50', 'max:99'],
            'horizon_days' => ['required', 'integer', 'min:7', 'max:60'],
            'expiry_warning_days' => ['required', 'integer', 'min:7', 'max:365'],
        ], [
            'bmkg_adm4.regex' => 'Format kode wilayah harus NN.NN.NN.NNNN, contoh 11.73.03.2014.',
            'bmkg_alert_mm.gte' => 'Ambang "prioritas tinggi" harus ≥ ambang "perlu ditinjau".',
        ]);
        Settings::setMany([
            'facility_name' => $d['facility_name'], 'bmkg_adm4' => $d['bmkg_adm4'] ?? '',
            'bmkg_watch_mm' => (float) $d['bmkg_watch_mm'], 'bmkg_alert_mm' => (float) $d['bmkg_alert_mm'],
            'bmkg_watchlist' => array_values(array_filter(array_map('trim', explode(',', (string) ($d['bmkg_watchlist'] ?? ''))))),
            'service_level' => $d['service_level'] / 100, 'horizon_days' => (int) $d['horizon_days'],
            'expiry_warning_days' => (int) $d['expiry_warning_days'],
        ]);

        return back()->with('success', 'Pengaturan disimpan. Prediksi dihitung ulang dengan pengaturan baru.');
    }

    /** Uji kode wilayah ke BMKG tanpa menyimpan. */
    public function probe(Request $request, WeatherService $weather): JsonResponse
    {
        $adm4 = (string) $request->validate(['adm4' => ['required', 'string']])['adm4'];
        if (! Bmkg::validAdm4($adm4)) {
            return response()->json(['ok' => false, 'message' => 'Format harus NN.NN.NN.NNNN (contoh 11.73.03.2014).']);
        }
        try {
            $r = $weather->probe($adm4);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'BMKG tidak mengenali kode ini atau sedang tidak dapat dihubungi.']);
        }
        $l = $r['location'];

        return response()->json(['ok' => true, 'message' => trim(($l['desa'] ?? '?').', '.($l['kecamatan'] ?? '?').', '.($l['kotkab'] ?? '?').' — prakiraan '.$r['days'].' hari tersedia.')]);
    }

    public function refreshBmkg(WeatherService $weather): RedirectResponse
    {
        try {
            $weather->refresh();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal mengambil prakiraan BMKG: '.$e->getMessage());
        }

        return back()->with('success', 'Prakiraan BMKG diperbarui.');
    }

    public function tokenStore(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:100']], ['name.required' => 'Beri nama integrasi, mis. "SIMRS Apotek".']);
        [, $plain] = ApiToken::issue($d['name'], $request->user()->id);

        return back()->with('newToken', $plain);
    }

    public function tokenRevoke(ApiToken $token): RedirectResponse
    {
        $token->update(['revoked_at' => now()]);

        return back()->with('success', 'Token dicabut.');
    }
}
