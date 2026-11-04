# FarmaSight Web (Laravel + Inertia + React)

Folder ini adalah **lapisan tambahan** di atas Laravel + Breeze (React). Isinya hanya berkas FarmaSight,
disalin menimpa proyek baru. Syarat: PHP 8.2+, Composer, Node 18+, dan layanan AI (`farmasight-ai`) berjalan.

## 1. Buat proyek dasar
```bash
composer create-project laravel/laravel farmasight-web
cd farmasight-web
composer require laravel/breeze --dev
php artisan breeze:install react        # pilih tanpa dark mode dan tanpa SSR; testing: PHPUnit atau Pest
```

## 2. Salin berkas ini ke proyek (timpa bila diminta)
Salin seluruh isi folder ini ke akar proyek. Berkas yang **menimpa** bawaan Breeze: `routes/web.php`, `vite.config.js`, dan `resources/views/app.blade.php`.
Berkas lain semuanya baru: `config/farmasight.php`, `routes/farmasight.php`, migrasi, model, service,
perintah artisan, `app/Support/*`, controller, halaman React, `resources/css/farmasight.css`, dan tes.

## 3. Atur `.env`
```
FARMASIGHT_URL=http://127.0.0.1:8000
FARMASIGHT_API_KEY=samakan-dengan-layanan-AI
FARMASIGHT_DEMO_MODE=true
# Lokasi prakiraan BMKG (kode wilayah tingkat IV: kelurahan/desa). WAJIB diisi agar cuaca aktif.
FARMASIGHT_BMKG_ADM4=11.73.03.2014
# Opsional: daftar obat "musiman" untuk pop-up (kode obat, pisahkan koma). ASUMSI AWAL, validasi dengan apoteker.
# FARMASIGHT_SEASONAL_DRUGS=paracetamol-500,ors,zinc-20,ctm-4,cetirizine-10,salbutamol-2
```
Contoh `11.73.03.2014` = Mesjid Punteuet, Kec. Blang Mangat, Kota Lhokseumawe. Ganti dengan desa/kelurahan fasilitas Anda
(lihat bagian *Mencari kode wilayah*).
Kunci harus sama dengan `FARMASIGHT_API_KEY` di layanan AI. Kunci hanya dipakai server-ke-server.

## 4. Jalankan
```bash
# terminal 1: layanan AI
cd ../farmasight-ai && FARMASIGHT_API_KEY=... uvicorn app.main:app --port 8000

# terminal 2: aplikasi web
php artisan migrate
php artisan farmasight:seed-demo          # obat, pemakaian, cuaca, transaksi resep sintetis + pengguna demo
php artisan farmasight:run-predictions    # prediksi + saran pemesanan  -> layar Ringkasan, Prediksi, Pemesanan, Cuaca
php artisan farmasight:run-associations   # aturan Apriori               -> layar Keterkaitan obat
php artisan farmasight:run-backtest       # AMC vs FarmaSight            -> layar Simulasi dampak (atau lewat tombolnya)
php artisan farmasight:fetch-bmkg         # prakiraan BMKG 3 harian      -> kartu cuaca, pop-up, layar Peringatan cuaca
npm install && npm run dev
php artisan serve
```
Buka http://127.0.0.1:8000, masuk dengan `demo@farmasight.test` / `password` (**hanya untuk lokal**; hapus
atau ganti sebelum di-deploy). Jalankan tes dengan `php artisan test`.

## 5. Jadwalkan prediksi harian
Tambahkan di `routes/console.php`:
```php
use Illuminate\Support\Facades\Schedule;
Schedule::command('farmasight:run-predictions')->dailyAt('02:00');
Schedule::command('farmasight:run-associations')->weeklyOn(1, '03:00');
Schedule::command('farmasight:fetch-bmkg')->everyThreeHours();   // BMKG memutakhirkan 2x sehari; batas 60 permintaan/menit/IP
```
(Backtest cukup dijalankan manual lewat tombol di layar Simulasi dampak, atau saat data bertambah.)
dan jalankan `php artisan schedule:work` (lokal) atau cron `* * * * * php artisan schedule:run` (server).

## Alur data
`Database → PredictionService → FarmaSightClient → layanan AI → prediction_runs (JSON)`
`→ RingkasanPresenter → Inertia props → Ringkasan.jsx`. Halaman tidak memanggil layanan AI saat dibuka,
jadi tetap cepat dan tetap tampil (data terakhir) walau layanan AI sedang mati.

## Layar yang tersedia
| Layar | Data | Catatan |
|---|---|---|
| Ringkasan | prediksi terakhir | KPI, prioritas, pola pemakaian, daftar tinjau |
| Prediksi obat | prediksi terakhir | cari, filter risiko, ekspor CSV |
| Saran pemesanan | prediksi + pemakaian | grafik riwayat+proyeksi (rentang 80%), alasan, **catatan keputusan** (setujui / ubah jumlah / abaikan, dengan alasan) |
| Keterkaitan obat | aturan Apriori | status stok & risiko obat pendamping |
| Simulasi dampak | backtest | target proposal selalu tampil; **perbandingan pada persediaan yang sama** (klaim yang sah) + kurva tingkat layanan; tabel indikator lama hanya pelengkap |
| Peringatan cuaca | prakiraan BMKG + prediksi | prakiraan 3 hari, status pemicu, obat musiman, pengaruh cuaca historis menurut model |

Keputusan petugas disimpan di `order_decisions`; sistem **tidak memesan obat**. Jumlah pada "Setujui saran"
diambil dari hasil prediksi di server (bukan dari kiriman browser), dan "Ubah jumlah" harus kelipatan kemasan
serta menyertakan alasan.

## Mesin peramal di layanan AI
Layanan AI kini memakai mesin `stat` (SES + kuantil galat empiris gabungan) sebagai bawaan; `FARMASIGHT_ENGINE=gbm` mengembalikan model lama.
Dasarnya studi di `farmasight-ai/experiments/BASE_MODEL.md` (data sintetis, dikonfirmasi pada seed baru). Akibat bagi aplikasi ini:
- Layar Simulasi menampilkan **perbandingan pada persediaan yang sama**. Jangan memakai tabel indikator tunggal sebagai klaim dampak:
  ia membandingkan dua titik operasi berbeda (mis. "kedaluwarsa 0 → 36" adalah artefak layanan 95%, bukan kerugian nyata).
- Target "WAPE turun ≥ 15%" tidak realistis pada riwayat ≤ 1,5 tahun (batas teoretis ≈ 14%); gunakan sasaran keputusan.
- Mesin `stat` tidak memakai cuaca historis, jadi kartu "pengaruh cuaca historis" biasanya kosong; cuaca bekerja lewat pemicu BMKG.
- Fixture tes `predictions.json` berasal dari mesin lama dan tetap sah (bentuk respons sama); `backtest.json` sudah dari mesin baru.

## Cuaca BMKG
Sumber: Data Prakiraan Cuaca Terbuka BMKG (`https://api.bmkg.go.id/publik/prakiraan-cuaca?adm4=...`), prakiraan 3 hari
per 3 jam, per kelurahan/desa.

- **Atribusi wajib.** BMKG mewajibkan pencantuman BMKG sebagai sumber di aplikasi. Kartu, pop-up, dan layar cuaca
  sudah menampilkannya; jangan dihapus.
- **Pemicu pop-up** (per hari, dari prakiraan): *Prioritas tinggi* bila hujan ≥ 50 mm/hari atau cuaca "lebat";
  *Perlu ditinjau* bila hujan ≥ 20 mm/hari, atau cuaca "sedang"/"petir". Acuannya klasifikasi hujan harian BMKG
  (sedang 20–50, lebat 50–100 mm/hari). Ambang ada di `config/farmasight.php` (`bmkg.rules`) dan berstatus **asumsi
  yang belum divalidasi**; proposal menyatakan manfaatnya diuji lewat backtest.
- **Pop-up** muncul sekali per prakiraan dan per level (di Ringkasan), tidak muncul bila prakiraan lebih dari 12 jam,
  dan berisi kalimat "Bukan prediksi penyakit". Ia memakai `<dialog>` bawaan browser (Esc dan fokus ditangani browser).
- **Riwayat prakiraan disimpan** di `weather_forecasts` (ringkasan + respons asli + level pemicu). API terbuka BMKG tidak
  menyediakan riwayat prakiraan, jadi hanya dengan menyimpannya mulai sekarang pemicu ini bisa diuji lewat backtest
  terhadap pemakaian obat nyata di kemudian hari.
- **Gagal ambil data**: data lama tetap utuh dan ditandai usang bila > 12 jam; aplikasi tidak error.
- BMKG di sini hanya **pemicu**. Model AI tetap memakai cuaca historis (saat ini sintetis); data historis BMKG
  (Data Online) perlu diminta terpisah.

### Catatan teknis yang perlu diketahui
- Field `tp` (curah hujan, mm) ada di respons asli BMKG tetapi **tidak tercantum di daftar field resmi**, dan satuan
  periodenya tidak didokumentasikan. Kode mengasumsikan mm per langkah 3 jam dan menjumlahkannya per hari. Bila `tp`
  hilang, pemicu otomatis beralih ke teks kondisi cuaca (dan layar memberi tahu).
- Hari pertama prakiraan hanya berisi sisa hari berjalan (ditandai "sisa hari"); jumlah hujannya lebih kecil dari hari penuh.
- Pengurai diuji dengan **respons asli BMKG** (contoh resmi `infoBMKG/data-cuaca`, Gambir, Jakarta). Panggilan langsung
  ke `api.bmkg.go.id` untuk lokasi Anda belum bisa saya uji dari sandbox; perintah `farmasight:fetch-bmkg` akan
  langsung menunjukkan bila kode wilayah tidak dikenali.

### Mencari kode wilayah (adm4)
Kode mengikuti daftar wilayah Kemendagri (dataset terbuka: github.com/cahyadsn/wilayah). Dari data tersebut:
Kota Lhokseumawe **11.73**; Kec. Banda Sakti 11.73.02; Kec. Blang Mangat 11.73.03 (Mesjid Punteuet = 11.73.03.2014);
Kabupaten Aceh Utara **11.08** (Kec. Tanah Pasir 11.08.13). Format adm4: `NN.NN.NN.NNNN`.

## PWA (dapat dipasang, tahan offline)
FarmaSight dapat dipasang di ponsel/desktop dan tetap menampilkan halaman yang **pernah dibuka** saat jaringan putus.

### Pemasangan
```bash
npm install -D vite-plugin-pwa workbox-precaching workbox-core workbox-window
npm run build          # menghasilkan public/sw.js (service worker) dan aset berhash di public/build
```
Berkas PWA di paket ini: `vite.config.js` (**menimpa** milik Breeze), `resources/views/app.blade.php` (**menimpa**; font eksternal dibuang,
tag PWA ditambahkan), `resources/js/sw.js`, `resources/js/pwa/*`, `resources/js/Components/fs/PwaManager.jsx`,
`resources/js/Pages/Offline.jsx`, `public/manifest.webmanifest`, `public/offline.html`, `public/icons/*`, `scripts/make-icons.py`.
Tambahkan ke `.gitignore`: `/public/sw.js`, `/public/sw.mjs`, `/public/workbox-*.js` (hasil build). Tambahkan di `package.json`:
`"test:pwa": "node --test \"tests/js/**/*.test.mjs\""` (tes SW hasil build dilewati bila belum ada `public/sw.js`).

Service worker **tidak aktif di mode dev** (`npm run dev`). Untuk mencobanya: `npm run build`, lalu `php artisan serve` dan buka
`http://127.0.0.1:8000` (localhost dikecualikan dari syarat HTTPS). Di produksi **wajib HTTPS**. Bila Anda beralih dari build ke dev,
hapus service worker lama di DevTools > Application > Service Workers.

### Konfigurasi server
- `/sw.js` jangan di-cache lama: `Cache-Control: no-cache` (nginx: `location = /sw.js { add_header Cache-Control "no-cache"; }`).
- Sajikan `.webmanifest` sebagai `application/manifest+json` (nginx: `types { application/manifest+json webmanifest; }`).
- Jangan menyaring `/sw.js`, `/manifest.webmanifest`, `/offline.html`, atau `/icons/*` lewat middleware autentikasi.

### Apa yang disimpan, dan apa yang tidak
| Hal | Perilaku |
|---|---|
| Aset hasil build (JS/CSS) | Precache, dilayani dari cache; versi baru menunggu pengguna menekan "Muat ulang" |
| Halaman aplikasi (GET): Ringkasan, Prediksi, Cuaca, Pemesanan, Keterkaitan, Simulasi | Network-first (batas 4 dtk), salinan terakhir dipakai bila offline/lambat/server 5xx |
| Halaman yang belum pernah dibuka, saat offline | Halaman "Offline" (Inertia) atau `/offline.html` |
| Login, registrasi, profil, logout, semua POST | **Tidak pernah** dicegat atau disimpan |
| Reload parsial Inertia, respons non-200, redirect | Tidak disimpan |
| 401/403/404/419/422 | Diteruskan apa adanya, **tidak** diganti salinan lama (sesi habis tidak disamarkan) |

### Kebijakan yang disengaja (baca sebelum menyetujui)
- **Data yang tampil dari cache selalu diberi tanda** ("Menampilkan data tersimpan, diperbarui ..."). Stok obat yang usang berbahaya jika
  tampak segar.
- **Pencatatan keputusan dinonaktifkan** saat offline *dan* saat halaman adalah salinan tersimpan (stok bisa sudah berubah). Tidak ada
  antrean tulis offline / background sync: keputusan atas data usang yang terkirim belakangan lebih berbahaya daripada menunggu koneksi.
- **Salinan lebih tua dari 7 hari tidak ditampilkan** dan dihapus.
- **Logout menghapus semua cache data pengguna** di perangkat itu. Namun bila sesi habis tanpa logout di perangkat bersama, salinan
  (maks. 7 hari) tetap bisa terlihat offline. Untuk perangkat bersama, pakai profil browser terpisah atau minta pengguna logout.
- Cache halaman dikunci per build; build baru membuang cache build lama (HTML lama merujuk aset berhash yang sudah tidak ada).

### Memeriksa
`php artisan test` tidak mencakup PWA. Jalankan `npm run test:pwa`. Lalu di Chrome: DevTools > Application > Manifest (tanpa galat,
"Installable"), Service Workers (status *activated*, scope `/`), centang *Offline* lalu muat ulang halaman yang pernah dibuka. Lighthouse
> PWA. Android: menu > "Pasang aplikasi". iOS Safari: Bagikan > "Tambah ke Layar Utama" (iOS tidak menampilkan tombol pasang otomatis).
Ikon dibuat ulang dengan `python scripts/make-icons.py` (butuh Pillow).

## Yang sengaja belum ada
- KPI "Risiko kedaluwarsa" tampil "—": butuh data batch/tanggal kedaluwarsa, tidak diisi angka karangan.
- Cuaca historis untuk model AI masih sintetis; pengaruh cuaca historis pada model belum terbukti (lihat uji banding).
- Pilihan horizon di Prediksi obat bersifat tampilan saja: horizon ditetapkan saat prediksi dijalankan.
- Halaman profil/login masih tampilan bawaan Breeze (belum di-restyle).
- Antrean tulis offline (background sync) untuk keputusan: sengaja tidak dibuat (lihat kebijakan PWA di atas).
- Notifikasi push (mis. peringatan cuaca di luar aplikasi): belum ada.
