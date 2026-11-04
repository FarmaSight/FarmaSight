# FarmaSight

Aplikasi Manajemen Data Kefarmasian dan Prediksi Persediaan Cerdas.

---

## 📋 Persiapan Sistem

Sebelum memulai instalasi, pastikan sistem Anda memenuhi persyaratan berikut:

- **PHP:** Versi 8.2 atau lebih baru
- **Composer:** Versi terbaru
- **Node.js:** Versi 18 atau lebih baru
- **NPM / Yarn:** Untuk manajemen paket frontend
- **Database:** PostgreSQL atau MySQL (sesuai konfigurasi `.env`)

---

## 🚀 Langkah Instalasi

Ikuti langkah-langkah di bawah ini untuk menjalankan FarmaSight secara lokal:

### 1. Kloning Repositori
```bash
git clone <URL_REPOSITORI_ANDA>
cd FarmaSight
```

### 2. Salin Konfigurasi Environment
Salin file `.env.example` menjadi `.env`:
```bash
cp .env.example .env
```

### 3. Instal Dependensi PHP
Gunakan Composer untuk menginstal seluruh dependensi backend:
```bash
composer install
```

### 4. Instal Dependensi Frontend
Gunakan NPM atau Yarn untuk menginstal dependensi frontend:
```bash
npm install
```

### 5. Generate Application Key
Buat key aplikasi Laravel yang baru:
```bash
php artisan key:generate
```

### 6. Konfigurasi Database
Buka file `.env` dan sesuaikan kredensial database Anda:
```env
DB_CONNECTION=pgsql # atau mysql
DB_HOST=127.0.0.1
DB_PORT=5432       # atau 3306 untuk MySQL
DB_DATABASE=nama_database_anda
DB_USERNAME=username_database_anda
DB_PASSWORD=password_database_anda
```
> **Catatan:** Pastikan Anda telah membuat database kosong sesuai nama yang didaftarkan pada file `.env`.

### 7. Jalankan Migrasi & Seeder
Bangun struktur tabel database dan isi dengan data awal:
```bash
php artisan migrate --seed
```

### 8. Build Aset Frontend
Jalankan server kompilasi frontend untuk pengembangan:
```bash
npm run dev
```

### 9. Jalankan Server Lokal
Jalankan server lokal Laravel:
```bash
php artisan serve
```

Aplikasi sekarang siap diakses melalui browser di **`http://localhost:8000`**.

---

## ⚙️ Perintah Tambahan / Analitik

FarmaSight memiliki beberapa perintah khusus untuk memproses data cuaca dan algoritma prediksi. Anda dapat menjalankannya sesuai kebutuhan:

- **Mengambil data BMKG:**
  ```bash
  php artisan fetch:bmkg
  ```
- **Menjalankan analisis asosiasi:**
  ```bash
  php artisan run:associations
  ```
- **Menjalankan modul prediksi persediaan:**
  ```bash
  php artisan run:predictions
  ```
- **Menjalankan simulasi pengujian (Backtest):**
  ```bash
  php artisan run:backtest
  ```

---

## 📄 Lisensi
Proyek ini dibuat untuk manajemen kefarmasian dan bersifat proprietary / internal.