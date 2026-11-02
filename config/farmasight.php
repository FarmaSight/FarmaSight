<?php

return [
    // Layanan AI (FastAPI). Panggilan server-ke-server; API key tidak pernah dikirim ke browser.
    'url' => env('FARMASIGHT_URL', 'http://127.0.0.1:8000'),
    'key' => env('FARMASIGHT_API_KEY'),
    'timeout' => (int) env('FARMASIGHT_TIMEOUT', 60),

    'facility_id' => env('FARMASIGHT_FACILITY_ID', 'fasilitas-demo'),
    'facility_name' => env('FARMASIGHT_FACILITY', 'Fasilitas kesehatan demo'),
    'horizon_days' => 14,
    'service_level' => 0.95,

    // true = tampilkan label "prototipe / data simulasi" seperti di desain Figma.
    // Setel false hanya setelah data fasilitas asli terhubung dan divalidasi.
    'demo_mode' => (bool) env('FARMASIGHT_DEMO_MODE', true),

    // Prakiraan cuaca BMKG (Data Prakiraan Cuaca Terbuka). Wajib mencantumkan BMKG sebagai sumber.
    'bmkg' => [
        // Kode wilayah tingkat IV (kelurahan/desa), format NN.NN.NN.NNNN. Contoh: 11.73.03.2014
        // (Mesjid Punteuet, Blang Mangat, Kota Lhokseumawe). Tidak ada nilai bawaan: pilih lokasi fasilitas Anda.
        'adm4' => env('FARMASIGHT_BMKG_ADM4'),
        'base_url' => 'https://api.bmkg.go.id',
        'timeout' => 15,
        // BMKG memutakhirkan data 2x sehari; lebih tua dari ini dianggap usang dan tidak memicu pop-up.
        'stale_hours' => 12,
        // Ambang pemicu (ASUMSI, perlu diuji lewat backtest). Acuan: klasifikasi hujan harian BMKG,
        // sedang 20-50 mm/hari, lebat 50-100 mm/hari.
        'rules' => ['watch_mm' => 20, 'alert_mm' => 50],
        // Daftar obat "musiman" yang ditampilkan di pop-up. ASUMSI AWAL, perlu divalidasi apoteker.
        'watchlist' => array_values(array_filter(explode(',', (string) env(
            'FARMASIGHT_SEASONAL_DRUGS', 'paracetamol-500,ors,zinc-20,ctm-4,cetirizine-10,salbutamol-2'
        )))),
    ],
];
