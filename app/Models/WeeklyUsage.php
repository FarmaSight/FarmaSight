<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeeklyUsage extends Model
{
    public $timestamps = false;

    // SQLite membandingkan tanggal sebagai teks pada kunci unik (drug_id, week_start).
    protected $dateFormat = 'Y-m-d';

    protected $guarded = [];

    protected $casts = ['week_start' => 'date', 'demand' => 'float', 'stockout_days' => 'integer'];

    public function drug(): BelongsTo
    {
        return $this->belongsTo(Drug::class);
    }

    /** Pemakaian mingguan terakhir (lama ke baru), tidak termasuk minggu berjalan yang belum lengkap. */
    public static function recentFor(string $drugCode, int $weeks): array
    {
        return static::query()
            ->whereHas('drug', fn ($q) => $q->where('code', $drugCode))
            ->where('week_start', '<', now()->startOfWeek()->toDateString())
            ->orderByDesc('week_start')
            ->limit($weeks)
            ->pluck('demand')
            ->reverse()
            ->values()
            ->map(fn ($v) => (float) $v)
            ->all();
    }
}
