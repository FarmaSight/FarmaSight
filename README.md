# FarmaSight

Aplikasi Laravel (Inertia + React, PWA) untuk memantau stok obat di fasilitas kesehatan: mencatat stok dan pemakaian,
memprediksi obat yang akan habis, menyarankan jumlah pesan, memberi peringatan cuaca dari BMKG, dan memperingatkan kedaluwarsa.
**Tidak ada identitas pasien.** Aplikasi **tidak memesan obat**; ia hanya memberi saran dan mencatat keputusan petugas.

## Apa yang ada

| Modul | Fungsi |
|---|---|
| **Stok** | Daftar obat, batch + tanggal kedaluwarsa, terima stok, catat pemakaian/resep (FEFO otomatis), opname/penyesuaian, hapus buku batch kedaluwarsa, riwayat transaksi (bisa dibatalkan), pesanan berjalan |
| **Prediksi** | Peluang habis, perkiraan hari habis, saran jumlah pesan (kelipatan kemasan), grafik riwayat + proyeksi, alasan. **Dihitung ulang otomatis setiap stok/pemakaian berubah** |
| **BMKG** | Prakiraan 3 hari per desa/kelurahan, diambil otomatis tiap 3 jam (dan saat halaman dibuka bila usang), disimpan sebagai riwayat; pemicu pop-up + layar Peringatan cuaca |
| **Analitik** | Keterkaitan obat (Apriori dari resep), Simulasi dampak (backtest vs AMC pada riwayat Anda sendiri) |
| **Integrasi** | Impor CSV (obat, stok awal, riwayat pemakaian, resep) dan **API token** `/api/v1` untuk menyambungkan SIMRS/sistem stok lain |
| **Admin** | Pengaturan (fasilitas, BMKG, ambang, target layanan), manajemen pengguna (admin/petugas), token API |
| **PWA** | Dapat dipasang, halaman yang pernah dibuka tetap tampil offline (diberi tanda; pencatatan keputusan dikunci saat offline) |

Layar Ringkasan, Daftar obat, dan Cuaca menyegarkan diri tiap menit (berhenti saat tab tersembunyi/offline).

## Pasang

Syarat: PHP 8.2+ (mysql, mbstring, xml, curl, zip), Composer, Node 18+, akses ke packagist.org dan npm.

```bash
./install.sh ../farmasight-app      # membuat Laravel + Breeze, menyalin berkas ini, build, migrasi
cd ../farmasight-app
php artisan farmasight:make-admin email@anda.id --name="Nama Anda"
php artisan serve                   # http://127.0.0.1:8000
```
`install.sh` juga mengaktifkan rute API, mematikan pendaftaran mandiri (akun dibuat admin), dan mengatur zona waktu Asia/Jakarta
(ubah `APP_TIMEZONE` di `.env` bila perlu: tanggal “hari ini” mengikutinya). Database bawaan mysql; untuk MySQL/PostgreSQL ubah `.env` lalu `php artisan migrate`.

**Mencoba dulu dengan data contoh:** `php artisan farmasight:seed-demo` (12 obat, 78 minggu riwayat, 1.500 resep; ditandai “Data contoh”).
Hapus sebelum memakai data asli: `php artisan farmasight:clear-demo`.

## Alur pemakaian pertama kali (data asli)

1. Masuk sebagai admin → **Pengaturan**: isi nama fasilitas dan **kode wilayah BMKG** (adm4, mis. `11.73.03.2014`), tekan “Uji kode ke BMKG”, simpan.
2. **Impor data CSV** (atau isi manual lewat Daftar obat): (a) Daftar obat → (b) Stok awal per batch → (c) Riwayat pemakaian 6–12 bulan terakhir (mingguan atau harian)
   → (d) opsional riwayat resep. Templat tersedia di halaman impor. Impor bersifat semua-atau-tidak-sama-sekali dengan daftar baris bermasalah.
3. Petugas harian: **Catat pemakaian** (per resep), **Terima stok** (isi tanggal kedaluwarsa), **Catat pesanan** setelah memesan ke pemasok.
4. Prediksi butuh minimal **8 minggu** riwayat per obat (disarankan ≥ 26). Obat dengan riwayat kurang tampil “Tinjau data”.

## Menyambungkan sistem stok yang sudah ada

Ada tiga cara, pilih yang cocok:

- **API (otomatis, disarankan):** admin membuat token di Pengaturan → sistem asal mengirim ke `POST /api/v1/stock/dispenses` (resep), `/stock/receipts` (penerimaan),
  atau `/stock/snapshot` (bila hanya bisa mengekspor saldo). Sertakan `external_ref` (ID unik dari sistem asal) agar pengiriman ulang tidak mencatat dua kali.
  Contoh dan daftar endpoint ada di Pengaturan. Obat harus terdaftar lebih dulu (`PUT /api/v1/drugs/{kode}`).
- **CSV berkala:** ekspor dari sistem asal, unggah di Impor data.
- **Input langsung** di aplikasi ini sebagai sistem stok utama.

> Penyambung khusus untuk produk tertentu (mis. SIMRS/e-Puskesmas tertentu) belum ada karena produknya belum diketahui. Cukup petakan ekspor/API produk itu ke endpoint di atas.

## Produksi

- Jadwal (wajib, untuk BMKG otomatis, penutupan harian, dan analitik): cron `* * * * * cd /path/app && php artisan schedule:run >> /dev/null 2>&1`.
  Isi jadwal: `fetch-bmkg` tiap 3 jam, `daily-close` 23:50 (saldo harian + hari obat kosong), `run-predictions` 02:00, `run-associations` Senin 03:00.
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…` (PWA butuh HTTPS), `php artisan config:cache route:cache`.
- Konfigurasi server PWA: lihat `docs/CATATAN-BMKG-PWA.md`. Cadangkan database secara rutin (buku besar stok adalah catatan resmi).
- Antrean tidak dipakai (pekerjaan latar berjalan setelah respons).

## Cara kerja prediksi (singkat, jujur)

Mesin PHP murni (`app/Forecast/Engine.php`): pelicinan eksponensial pada pemakaian mingguan yang sudah dikoreksi (hari obat kosong, minggu tanpa catatan = 0, lonjakan ekstrem dibatasi),
ketidakpastian dari kuantil galat historis, kebijakan stok tinjau-berkala (R,S) dengan target tingkat layanan (Pengaturan). Prediksi memperhitungkan stok, pesanan yang diperkirakan tiba dalam horizon, waktu tunggu, dan periode tinjau obat.

Batasan: tidak memodelkan musim/cuaca historis (cuaca = pemicu peringatan BMKG, bukan masukan model); akurasi **belum divalidasi pada data fasilitas Anda**
sampai Anda menjalankan **Simulasi dampak** pada riwayat nyata; ambang cuaca dan daftar obat musiman adalah asumsi awal yang perlu divalidasi apoteker.
Klaim dampak hanya sah lewat perbandingan “pada persediaan yang sama” di layar Simulasi.

## Pengujian

```bash
php artisan test      # unit (mesin, Apriori, CSV, BMKG, presenter) + fitur (alur stok, FEFO, impor, API, akses, BMKG)
npm run test:pwa      # service worker
```
