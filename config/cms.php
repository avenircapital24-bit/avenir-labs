<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dashboard dan editor admin yang baru
    |--------------------------------------------------------------------------
    | true  : /admin/dashboard memakai tampilan baru, tombol tambah dan ubah tulisan membuka /admin/tulis.
    | false : semuanya kembali ke tampilan lama tanpa perlu deploy ulang (php artisan config:clear).
    | Halaman admin lama yang sudah punya tampilan baru diarahkan ke sana. ?lama=1 di belakang alamat lamanya membuka yang lama,
    | misalnya /admin/dashboard-lama?lama=1 atau /admin/articles?lama=1.
    */
    'admin_baru' => (bool) env('ADMIN_CMS_BARU', true),

    // true  : honor mitra dihitung per tulisan menurut Pedoman Penilaian dan Honorarium (app/Services/Honor).
    // false : kembali ke pembagian budget bulanan menurut tayangan. Catatan keduanya tidak saling menghapus.
    'honor_pedoman' => (bool) env('ADMIN_CMS_HONOR_PEDOMAN', true),

    // Agen AI yang mengusulkan nilai tulisan mitra. Mati dari awal, karena naskah yang belum tayang dikirim ke penyedia AI dan tiap pemakaian berbayar.
    // Sebelum dinyalakan: GEMINI_API_KEY harus dari proyek Google yang penagihannya aktif. Di kuota gratis, Google boleh memakai isi naskah untuk memperbaiki produknya.
    'agen_nilai' => (bool) env('ADMIN_CMS_AGEN_NILAI', false),
    'agen_nilai_batas' => (int) env('ADMIN_CMS_AGEN_NILAI_BATAS', 60), // paling banyak segini usulan sebulan, seluruh tim

    // Cara lama. Honor mitra bulan ini dan sesudahnya disetujui lewat dashboard. Bulan sebelumnya dibayar dengan cara lama, jadi tidak dimunculkan.
    'honor_mulai' => env('ADMIN_CMS_HONOR_MULAI', '2026-12'),

    // Data ringkasan yang berat (trafik setahun, kelengkapan emiten) disimpan sebentar supaya halaman cepat dibuka.
    'cache_menit' => (int) env('ADMIN_CMS_CACHE_MENIT', 10),

    // true : workspace mitra (/mitra/dashboard) memakai tampilan baru, ?lama=1 di belakang alamat lamanya membuka yang lama. false : semuanya kembali ke yang lama.
    'mitra_baru' => (bool) env('CMS_MITRA_BARU', true),

    // Menu dashboard yang isinya satu file per menu (app/Services/Cms/Menu)
    'modul' => [
        App\Services\Cms\Menu\Ai::class,
        App\Services\Cms\Menu\ModelAi::class,
        App\Services\Cms\Menu\KunciLayanan::class,
        App\Services\Cms\Menu\Mcp::class,
        App\Services\Cms\Menu\Log::class,
        App\Services\Cms\Menu\Halaman::class,
        App\Services\Cms\Menu\DeskBrief::class,
        App\Services\Cms\Menu\Ownership::class,
        App\Services\Cms\Menu\Rekap::class,
        App\Services\Cms\Menu\Eod::class,
        App\Services\Cms\Menu\Rasio::class,
        App\Services\Cms\Menu\Email::class,
        App\Services\Cms\Menu\Notifikasi::class,
        App\Services\Cms\Menu\OrderDesk::class,
        App\Services\Cms\Menu\Makro::class,
        App\Services\Cms\Menu\Akun::class,
        App\Services\Cms\Menu\ProfilEmiten::class,
    ],
];
