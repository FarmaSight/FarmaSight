<?php

namespace App\Services;

use App\Models\Drug;
use App\Models\PrescriptionTransaction;
use App\Models\User;
use App\Models\WeeklyUsage;
use App\Support\Csv;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Impor CSV. Semua baris diperiksa lebih dulu; bila ada satu saja yang salah, TIDAK ADA yang dimasukkan
 * dan daftar kesalahan (nomor baris + sebab) dikembalikan, sehingga stok tidak pernah terisi setengah.
 */
class ImportService
{
    public const MAX_ROWS = 50000;

    public const TYPES = [
        'obat' => 'Daftar obat (data induk)',
        'stok' => 'Stok awal / penerimaan per batch',
        'pemakaian' => 'Riwayat pemakaian (mingguan atau harian)',
        'resep' => 'Riwayat resep (untuk keterkaitan obat)',
    ];

    public const TEMPLATES = [
        'obat' => "kode,nama,satuan,kemasan,waktu_tunggu_hari,periode_tinjau_hari,kategori\nparacetamol-500,Parasetamol 500 mg,tablet,100,7,7,Analgesik\nors,Oralit,sachet,50,7,7,Rehidrasi\n",
        'stok' => "kode,jumlah,no_batch,kedaluwarsa,tanggal_terima,pemasok\nparacetamol-500,1500,B2301,2027-08-31,2026-11-01,PBF Contoh\nors,300,B77,2027-03-31,2026-11-01,\n",
        'pemakaian' => "kode,tanggal,jumlah,hari_kosong\nparacetamol-500,2026-09-07,420,0\nparacetamol-500,2026-09-14,455,1\n",
        'resep' => "id_resep,kode\nR001,paracetamol-500\nR001,ctm-4\nR002,ors\n",
    ];

    public function __construct(private StockService $stock)
    {
    }

    /** @return array{ok: bool, imported: int, errors: string[], notes: string[]} */
    public function import(string $type, string $csv, ?User $user = null): array
    {
        $r = match ($type) {
            'obat' => $this->obat($csv),
            'stok' => $this->stok($csv, $user),
            'pemakaian' => $this->pemakaian($csv),
            'resep' => $this->resep($csv),
            default => ['ok' => false, 'imported' => 0, 'errors' => ['Jenis impor tidak dikenal.'], 'notes' => []],
        };
        if ($r['ok']) {
            Settings::bump();
        }

        return $r;
    }

    private function fail(array $errors, array $notes = []): array
    {
        return ['ok' => false, 'imported' => 0, 'errors' => array_slice($errors, 0, 50), 'notes' => $notes];
    }

    private function load(string $csv, array $aliases, array $required): array
    {
        $p = Csv::parse($csv, $aliases);
        $miss = array_intersect($required, $p['missing']);
        if ($miss) {
            return [null, ['Kolom wajib tidak ditemukan: '.implode(', ', $miss).'. Unduh templat untuk melihat judul kolom yang benar.']];
        }
        if ($p['rows'] === []) {
            return [null, ['File kosong: tidak ada baris data.']];
        }
        if (count($p['rows']) > self::MAX_ROWS) {
            return [null, ['Terlalu banyak baris (maksimal '.self::MAX_ROWS.'). Pecah menjadi beberapa file.']];
        }

        return [$p, []];
    }

    private function obat(string $csv): array
    {
        [$p, $err] = $this->load($csv, [
            'kode' => ['code', 'kode_obat'], 'nama' => ['name', 'nama_obat'], 'satuan' => ['unit'], 'kemasan' => ['pack_size', 'isi_kemasan'],
            'waktu_tunggu_hari' => ['lead_time_days', 'lead_time', 'waktu_tunggu'], 'periode_tinjau_hari' => ['review_period_days', 'periode_tinjau'],
            'kategori' => ['category'],
        ], ['kode', 'nama']);
        if (! $p) {
            return $this->fail($err);
        }
        $rows = [];
        $seen = [];
        foreach ($p['rows'] as $i => $r) {
            $ln = 'Baris '.$p['line_of'][$i].': ';
            if ($r['kode'] === '' || $r['nama'] === '') {
                $err[] = $ln.'kode dan nama wajib diisi.';
                continue;
            }
            if (! preg_match('/^[A-Za-z0-9._-]{1,60}$/', $r['kode'])) {
                $err[] = $ln.'kode hanya boleh huruf, angka, titik, minus, garis bawah.';
                continue;
            }
            if (isset($seen[strtolower($r['kode'])])) {
                $err[] = $ln."kode {$r['kode']} muncul dua kali.";
                continue;
            }
            $seen[strtolower($r['kode'])] = true;
            $int = function (string $k, int $def, int $min, int $max) use ($r, &$err, $ln) {
                if (($r[$k] ?? '') === '') {
                    return $def;
                }
                $n = Csv::number($r[$k]);
                if ($n === null || $n != (int) $n || $n < $min || $n > $max) {
                    $err[] = $ln."$k harus bilangan bulat $min $max.";

                    return $def;
                }

                return (int) $n;
            };
            $rows[] = [
                'code' => $r['kode'], 'name' => $r['nama'], 'unit' => ($r['satuan'] ?? '') ?: 'tablet',
                'pack_size' => $int('kemasan', 1, 1, 1000000), 'lead_time_days' => $int('waktu_tunggu_hari', 7, 1, 365),
                'review_period_days' => $int('periode_tinjau_hari', 7, 1, 365), 'category' => ($r['kategori'] ?? '') ?: null,
            ];
        }
        if ($err) {
            return $this->fail($err);
        }
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                $code = $row['code'];
                unset($row['code']);
                Drug::updateOrCreate(['code' => $code], $row + ['active' => true]);
            }
        });

        return ['ok' => true, 'imported' => count($rows), 'errors' => [], 'notes' => ['Obat yang kodenya sudah ada diperbarui datanya; stoknya tidak diubah.']];
    }

    private function stok(string $csv, ?User $user): array
    {
        [$p, $err] = $this->load($csv, [
            'kode' => ['code', 'kode_obat'], 'jumlah' => ['quantity', 'qty', 'stok'], 'no_batch' => ['batch', 'batch_no', 'nomor_batch'],
            'kedaluwarsa' => ['expiry', 'expiry_date', 'ed', 'tanggal_kedaluwarsa'], 'tanggal_terima' => ['received_on', 'tanggal'], 'pemasok' => ['supplier'],
        ], ['kode', 'jumlah']);
        if (! $p) {
            return $this->fail($err);
        }
        $drugs = Drug::pluck('id', 'code');
        $today = now()->toDateString();
        $rows = [];
        foreach ($p['rows'] as $i => $r) {
            $ln = 'Baris '.$p['line_of'][$i].': ';
            if (! isset($drugs[$r['kode']])) {
                $err[] = $ln."kode obat {$r['kode']} belum terdaftar (impor daftar obat dulu).";
                continue;
            }
            $q = Csv::number($r['jumlah']);
            if ($q === null || $q <= 0) {
                $err[] = $ln.'jumlah harus angka lebih dari 0.';
                continue;
            }
            $exp = ($r['kedaluwarsa'] ?? '') === '' ? null : Csv::date($r['kedaluwarsa']);
            if (($r['kedaluwarsa'] ?? '') !== '' && $exp === null) {
                $err[] = $ln.'tanggal kedaluwarsa tidak valid (pakai YYYY-MM-DD atau DD/MM/YYYY).';
                continue;
            }
            $recv = ($r['tanggal_terima'] ?? '') === '' ? $today : Csv::date($r['tanggal_terima']);
            if ($recv === null || $recv > $today) {
                $err[] = $ln.'tanggal terima tidak valid atau di masa depan.';
                continue;
            }
            if ($exp !== null && $exp < $recv) {
                $err[] = $ln.'kedaluwarsa sebelum tanggal terima.';
                continue;
            }
            $rows[] = [Drug::find($drugs[$r['kode']]), $q, $recv, ($r['no_batch'] ?? '') ?: null, $exp, ($r['pemasok'] ?? '') ?: null];
        }
        if ($err) {
            return $this->fail($err);
        }
        DB::transaction(function () use ($rows, $user) {
            foreach ($rows as [$drug, $q, $recv, $batch, $exp, $sup]) {
                $this->stock->receive($drug, $q, $recv, $batch, $exp, $sup, $user, 'import', null, null, 'Impor CSV');
            }
        });

        return ['ok' => true, 'imported' => count($rows), 'errors' => [], 'notes' => ['Setiap baris menjadi satu batch dan menambah stok. Jangan impor file yang sama dua kali.']];
    }

    private function pemakaian(string $csv): array
    {
        [$p, $err] = $this->load($csv, [
            'kode' => ['code', 'kode_obat'], 'tanggal' => ['date', 'minggu_mulai', 'week_start', 'minggu'], 'jumlah' => ['quantity', 'qty', 'demand', 'pemakaian'],
            'hari_kosong' => ['stockout_days', 'hari_stok_kosong'],
        ], ['kode', 'tanggal', 'jumlah']);
        if (! $p) {
            return $this->fail($err);
        }
        $drugs = Drug::pluck('id', 'code');
        $agg = [];
        foreach ($p['rows'] as $i => $r) {
            $ln = 'Baris '.$p['line_of'][$i].': ';
            if (! isset($drugs[$r['kode']])) {
                $err[] = $ln."kode obat {$r['kode']} belum terdaftar.";
                continue;
            }
            $d = Csv::date($r['tanggal']);
            $q = Csv::number($r['jumlah']);
            if ($d === null || $q === null || $q < 0) {
                $err[] = $ln.'tanggal atau jumlah tidak valid.';
                continue;
            }
            $so = ($r['hari_kosong'] ?? '') === '' ? 0 : Csv::number($r['hari_kosong']);
            if ($so === null || $so < 0 || $so > 7) {
                $err[] = $ln.'hari_kosong harus 0–7.';
                continue;
            }
            $week = Carbon::parse($d)->startOfWeek()->toDateString();
            if ($week >= now()->startOfWeek()->toDateString()) {
                $err[] = $ln.'minggu berjalan belum lengkap; catat lewat menu Pemakaian.';
                continue;
            }
            $k = $drugs[$r['kode']].'|'.$week;
            $agg[$k] = ['drug_id' => $drugs[$r['kode']], 'week_start' => $week,
                'demand' => ($agg[$k]['demand'] ?? 0) + $q, 'stockout_days' => (int) max($agg[$k]['stockout_days'] ?? 0, $so)];
        }
        if ($err) {
            return $this->fail($err);
        }
        DB::transaction(function () use ($agg) {
            foreach (array_chunk(array_values($agg), 500) as $chunk) {
                WeeklyUsage::upsert($chunk, ['drug_id', 'week_start'], ['demand', 'stockout_days']);
            }
        });

        return ['ok' => true, 'imported' => count($agg), 'errors' => [],
            'notes' => ['Baris dijumlahkan per obat per minggu (Senin–Minggu). Data minggu yang sama menggantikan yang lama. Stok tidak berubah.']];
    }

    private function resep(string $csv): array
    {
        [$p, $err] = $this->load($csv, ['id_resep' => ['resep', 'transaksi', 'id'], 'kode' => ['code', 'kode_obat']], ['id_resep', 'kode']);
        if (! $p) {
            return $this->fail($err);
        }
        $codes = Drug::pluck('code')->flip();
        $by = [];
        foreach ($p['rows'] as $i => $r) {
            if ($r['id_resep'] === '' || ! isset($codes[$r['kode']])) {
                $err[] = 'Baris '.$p['line_of'][$i].': id_resep kosong atau kode obat belum terdaftar.';
                continue;
            }
            $by[$r['id_resep']][$r['kode']] = true;
        }
        if ($err) {
            return $this->fail($err);
        }
        $now = now();
        DB::transaction(function () use ($by, $now) {
            foreach (array_chunk(array_values($by), 500) as $chunk) {
                DB::table('prescription_transactions')->insert(array_map(
                    fn ($set) => ['items' => json_encode(array_keys($set)), 'created_at' => $now, 'updated_at' => $now], $chunk));
            }
        });

        return ['ok' => true, 'imported' => count($by), 'errors' => [], 'notes' => ['Hanya kode obat per resep yang disimpan; tidak ada identitas pasien.']];
    }
}
