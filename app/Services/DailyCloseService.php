<?php

namespace App\Services;

use App\Models\Drug;
use App\Models\StockSnapshot;
use App\Models\WeeklyUsage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Penutupan harian: menyimpan saldo akhir hari dan menghitung "hari obat kosong" pada minggu berjalan.
 * Hari kosong dipakai mesin untuk mengoreksi permintaan yang tertahan karena stok habis.
 */
class DailyCloseService
{
    /** @return int jumlah obat yang dicatat */
    public function run(?string $day = null): int
    {
        $day ??= now()->toDateString();
        $week = Carbon::parse($day)->startOfWeek()->toDateString();
        $since = Carbon::parse($day)->subWeeks(8)->startOfWeek()->toDateString();
        $count = 0;

        // Obat yang tidak dipakai 8 minggu terakhir dianggap tidak aktif dipakai: stok 0-nya bukan "kekosongan".
        $inUse = WeeklyUsage::where('week_start', '>=', $since)->where('demand', '>', 0)->distinct()->pluck('drug_id')->flip();

        DB::transaction(function () use ($day, $week, $inUse, &$count) {
            foreach (Drug::where('active', true)->get() as $d) {
                StockSnapshot::updateOrCreate(['drug_id' => $d->id, 'day' => $day], ['balance' => $d->stock_on_hand]);
                $count++;
                if (! isset($inUse[$d->id])) {
                    continue;
                }
                $so = StockSnapshot::where('drug_id', $d->id)->where('day', '>=', $week)->where('day', '<=', $day)
                    ->where('balance', '<=', 0)->count();
                $row = WeeklyUsage::firstOrCreate(['drug_id' => $d->id, 'week_start' => $week], ['demand' => 0, 'stockout_days' => 0]);
                $row->stockout_days = (int) min(7, max($row->stockout_days, $so));
                $row->save();
            }
        });

        return $count;
    }
}
