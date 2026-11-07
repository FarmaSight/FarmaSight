# Catatan teknis: BMKG dan PWA

## Cuaca BMKG
Sumber: Data Prakiraan Cuaca Terbuka BMKG (`https://api.bmkg.go.id/publik/prakiraan-cuaca?adm4=...`), prakiraan 3 hari
per 3 jam, per kelurahan/desa.

- **Atribusi wajib.** BMKG mewajibkan pencantuman BMKG sebagai sumber di aplikasi. Kartu, pop-up, dan layar cuaca
  sudah menampilkannya; jangan dihapus.
- **Pemicu pop-up** (per hari, dari prakiraan): *Prioritas tinggi* bila hujan ≥ 50 mm/hari atau cuaca "lebat";
  *Perlu ditinjau* bila hujan ≥ 20 mm/hari, atau cuaca "sedang"/"petir". Acuannya klasifikasi hujan harian BMKG
  (sedang 20–50, lebat 50–100 mm/hari). Ambang bisa diubah di menu Pengaturan (nilai awal di `config/farmasight.php`) dan berstatus **asumsi
  yang belum divalidasi**; proposal menyatakan manfaatnya diuji lewat backtest.
- **Pop-up** muncul sekali per prakiraan dan per level (di Ringkasan), tidak muncul bila prakiraan lebih dari 12 jam,
  dan berisi kalimat "Bukan prediksi penyakit". Ia memakai `<dialog>` bawaan browser (Esc dan fokus ditangani browser).
- **Riwayat prakiraan disimpan** di `weather_forecasts` (ringkasan + respons asli + level pemicu). API terbuka BMKG tidak
  menyediakan riwayat prakiraan, jadi hanya dengan menyimpannya mulai sekarang pemicu ini bisa diuji lewat backtest
  terhadap pemakaian obat nyata di kemudian hari.
- **Gagal ambil data**: data lama tetap utuh dan ditandai usang bila > 12 jam; aplikasi tidak error.
- BMKG di sini hanya **pemicu**. Mesin prediksi bawaan tidak memakai cuaca historis; cuaca bekerja sebagai pemicu peringatan.

### Catatan teknis yang perlu diketahui
- Field `tp` (curah hujan, mm) ada di respons asli BMKG tetapi **tidak tercantum di daftar field resmi**, dan satuan
  periodenya tidak didokumentasikan. Kode mengasumsikan mm per langkah 3 jam dan menjumlahkannya per hari. Bila `tp`
  hilang, pemicu otomatis beralih ke teks kondisi cuaca (dan layar memberi tahu).
- Hari pertama prakiraan hanya berisi sisa hari berjalan (ditandai "sisa hari"); jumlah hujannya lebih kecil dari hari penuh.
- Pengurai diuji dengan **respons asli BMKG** (contoh resmi `infoBMKG/data-cuaca`, Gambir, Jakarta). Panggilan langsung
  ke `api.bmkg.go.id` untuk lokasi Anda belum bisa saya uji dari sandbox; tombol “Uji kode ke BMKG” di Pengaturan atau
  perintah `farmasight:fetch-bmkg` akan langsung menunjukkan bila kode wilayah tidak dikenali.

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

