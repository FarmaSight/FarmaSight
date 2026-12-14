<?php

return [
    'public_demo' => defined('FARMASIGHT_PUBLIC_DEMO'),
    // Nilai awal. Sebagian besar dapat diubah dari layar Pengaturan (disimpan di database dan menimpa nilai ini).
    'facility_name' => env('FARMASIGHT_FACILITY', 'Fasilitas Kesehatan'),
    'horizon_days' => (int) env('FARMASIGHT_HORIZON_DAYS', 14),
    'service_level' => (float) env('FARMASIGHT_SERVICE_LEVEL', 0.95),
    'expiry_warning_days' => (int) env('FARMASIGHT_EXPIRY_WARNING_DAYS', 90),

    // Prakiraan cuaca BMKG (Data Prakiraan Cuaca Terbuka). Wajib mencantumkan BMKG sebagai sumber.
    'bmkg' => [
        // Kode wilayah tingkat IV (kelurahan/desa), format NN.NN.NN.NNNN. Bisa diisi dari layar Pengaturan.
        'adm4' => env('FARMASIGHT_BMKG_ADM4'),
        'base_url' => 'https://api.bmkg.go.id',
        'timeout' => 15,
        // BMKG memutakhirkan data 2x sehari; lebih tua dari ini dianggap usang dan tidak memicu pop-up.
        'stale_hours' => 12,
        // Prakiraan lebih tua dari ini diambil ulang otomatis saat halaman dibuka (selain jadwal).
        'refresh_hours' => 3,
        // Ambang pemicu (ASUMSI, perlu diuji lewat backtest). Acuan: klasifikasi hujan harian BMKG,
        // sedang 20-50 mm/hari, lebat 50-100 mm/hari.
        'rules' => ['watch_mm' => 20, 'alert_mm' => 50],
        // Daftar obat "musiman" untuk pop-up. ASUMSI AWAL, perlu divalidasi apoteker. Bisa diubah di Pengaturan.
        'watchlist' => array_values(array_filter(explode(',', (string) env(
            'FARMASIGHT_SEASONAL_DRUGS', 'paracetamol-500,ors,zinc-20,ctm-4,cetirizine-10,salbutamol-2'
        )))),
    ],
];
