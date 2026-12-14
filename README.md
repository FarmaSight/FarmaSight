# FarmaSight

FarmaSight membantu petugas farmasi melihat obat yang berisiko habis, meninjau riwayat pemakaian, dan menentukan jumlah yang perlu dipesan.

**[Coba demo langsung](https://farmasight-demo.vercel.app/)** · [Lihat studi kasus](https://ibrakhalid.dev/projects/farmasight/)

Demo langsung membuka **Ringkasan stok** sebagai petugas. Kamu bisa mencoba alur berikut tanpa membuat akun.

1. Buka **Prediksi obat** untuk melihat perkiraan kebutuhan dan risiko kehabisan stok.
2. Pilih **Saran pemesanan**. Tinjau jumlah yang disarankan, lalu pilih **Abaikan**, isi alasan contoh, dan klik **Simpan keputusan**. Hasilnya muncul di **Catatan keputusan**.
3. Buka **Simulasi dampak** untuk membandingkan hasil perhitungan dengan metode rata-rata pemakaian bulanan (AMC).
4. Pilih **Ulangi demo** di bagian bawah menu untuk kembali ke data awal.

Demo menggunakan 12 obat, 78 minggu riwayat pemakaian, dan 1.500 resep sintetis. Gunakan data contoh saja. Perubahan berlaku sementara untuk sesi pengunjung dan dapat hilang saat server berganti. Keputusan yang dicatat tidak mengirim pesanan ke pemasok. Akses admin, integrasi API, pemasangan PWA, dan pengaturan lokasi BMKG tersedia pada instalasi mandiri.

## Fitur aplikasi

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

## Menjalankan aplikasi di komputer sendiri

Gunakan PHP 8.5 dengan ekstensi PDO SQLite, mbstring, XML, cURL dan ZIP, Composer 2, serta Node.js 24 dan npm. Versi demo memakai Laravel 13, Inertia, dan React. Mesin prediksi PHP di `app/Forecast` berjalan tanpa layanan Python. [FarmaSightAI](https://github.com/FarmaSight/FarmaSightAI) berisi layanan eksperimen terpisah.

Langkah berikut menggunakan branch `demo/vercel` yang mendukung SQLite. Jalankan dari folder baru dengan akun GitHub yang memiliki akses ke repo.

```bash
git clone --branch demo/vercel https://github.com/FarmaSight/FarmaSight.git
cd FarmaSight
composer install
npm ci --legacy-peer-deps
php -r "copy('.env.example', '.env'); touch('database/database.sqlite');"
php artisan key:generate
```

Di `.env`, atur nilai berikut. Biarkan `DB_DATABASE` dikomentari agar Laravel memakai file `database/database.sqlite`.

```dotenv
APP_NAME=FarmaSight
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=sqlite
```

Siapkan data dan buat akun lokal. Saat diminta, masukkan kata sandi pilihanmu dengan minimal delapan karakter.

```bash
php artisan migrate
php artisan farmasight:seed-demo
php artisan farmasight:run-associations
php artisan farmasight:run-backtest
php artisan farmasight:make-admin admin@example.test
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Buka [halaman masuk lokal](http://127.0.0.1:8000/login) dengan `admin@example.test` dan kata sandi tadi. Untuk sesi berikutnya, cukup jalankan kembali perintah `php artisan serve`. Seed hanya dijalankan sekali pada database kosong.

Mode demo publik aktif khusus lewat entry point paket Vercel. Server lokal menggunakan autentikasi biasa. Gunakan database terpisah untuk data operasional.

<details>
<summary>Memperbarui demo Vercel (pemilik proyek)</summary>

Gunakan checkout bersih branch `demo/vercel` setelah instalasi dependency dan build frontend. Jalankan `php scripts/package-demo.php` untuk membuat folder `.vercel-package` baru berisi aset, kode runtime, dan database sintetis. Simpan `APP_KEY` sebagai secret pada project Vercel. Dari folder `.vercel-package`, jalankan `vercel deploy --prod --project farmasight-demo`. Setiap build membuat data awal baru. Folder paket lama harus dipindahkan sebelum membangun ulang.

</details>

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
