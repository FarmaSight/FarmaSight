<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Pengaturan yang bisa diubah dari aplikasi (tabel `settings`), dengan nilai awal dari config/farmasight.php (.env).
 * `data_version` naik setiap kali stok/pemakaian/pengaturan berubah, sehingga prediksi tahu kapan harus dihitung ulang.
 */
final class Settings
{
    /** kunci => [config default, tipe] */
    public const KEYS = [
        'facility_name' => ['farmasight.facility_name', 'string'],
        'bmkg_adm4' => ['farmasight.bmkg.adm4', 'string'],
        'bmkg_watch_mm' => ['farmasight.bmkg.rules.watch_mm', 'float'],
        'bmkg_alert_mm' => ['farmasight.bmkg.rules.alert_mm', 'float'],
        'bmkg_watchlist' => ['farmasight.bmkg.watchlist', 'array'],
        'service_level' => ['farmasight.service_level', 'float'],
        'horizon_days' => ['farmasight.horizon_days', 'int'],
        'expiry_warning_days' => ['farmasight.expiry_warning_days', 'int'],
    ];

    private static ?array $memo = null;
    private static ?int $appId = null;

    private static function rows(): array
    {
        $id = spl_object_id(app());
        if (self::$memo === null || self::$appId !== $id) {
            self::$appId = $id;
            self::$memo = DB::table('settings')->pluck('value', 'key')->map(fn ($v) => json_decode((string) $v, true))->all();
        }

        return self::$memo;
    }

    public static function flush(): void
    {
        self::$memo = null;
    }

    public static function get(string $key): mixed
    {
        $rows = self::rows();
        if (array_key_exists($key, $rows) && $rows[$key] !== null && $rows[$key] !== '') {
            return $rows[$key];
        }
        [$cfg, $type] = self::KEYS[$key] ?? [null, 'string'];
        $v = $cfg ? config($cfg) : null;

        return match ($type) {
            'float' => (float) $v, 'int' => (int) $v, 'array' => (array) $v, default => $v,
        };
    }

    public static function set(string $key, mixed $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value)]);
        self::flush();
    }

    public static function setMany(array $values): void
    {
        foreach ($values as $k => $v) {
            if (isset(self::KEYS[$k])) {
                self::set($k, $v);
            }
        }
        self::bump();
    }

    public static function dataVersion(): int
    {
        return (int) (self::rows()['data_version'] ?? 0);
    }

    /** Tandai data berubah (dipanggil setelah transaksi stok/pemakaian/pengaturan). */
    public static function bump(): void
    {
        self::set('data_version', (int) floor(microtime(true) * 1000));
    }

    public static function facilityName(): string
    {
        return (string) self::get('facility_name');
    }

    public static function adm4(): ?string
    {
        $c = self::get('bmkg_adm4');

        return Bmkg::validAdm4(is_string($c) ? $c : null) ? $c : null;
    }

    public static function rules(): array
    {
        return ['watch_mm' => (float) self::get('bmkg_watch_mm'), 'alert_mm' => (float) self::get('bmkg_alert_mm')];
    }

    public static function watchlist(): array
    {
        return array_values(array_filter((array) self::get('bmkg_watchlist')));
    }

    public static function serviceLevel(): float
    {
        return min(0.999, max(0.5, (float) self::get('service_level')));
    }

    public static function horizonDays(): int
    {
        return max(7, (int) self::get('horizon_days'));
    }

    public static function expiryWarningDays(): int
    {
        return max(7, (int) self::get('expiry_warning_days'));
    }
}
