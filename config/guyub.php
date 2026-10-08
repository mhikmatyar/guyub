<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Data demo
    |--------------------------------------------------------------------------
    |
    | Dipakai DemoTenantSeeder (perumahan contoh untuk development & pelatihan).
    | PIN ini berlaku untuk akun pengurus dan akun kelompok ronda demo.
    | Seeder demo menolak dijalankan di environment production.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Ronda
    |--------------------------------------------------------------------------
    |
    | cutoff_hour: jam batas "malam ronda" (waktu perumahan). Sebelum jam ini,
    | kegiatan masih dihitung milik malam sebelumnya, dan login akun kelompok
    | berakhir tepat pada jam ini.
    |
    */

    'patrol' => [
        'cutoff_hour' => 12,
    ],

    /*
    |--------------------------------------------------------------------------
    | WA gateway (laporan harian otomatis, PRD F-15b)
    |--------------------------------------------------------------------------
    |
    | Layanan pihak ketiga pengirim pesan WhatsApp (mis. Fonnte). Bila salah satu
    | nilai kosong, laporan tidak dikirim otomatis; tombol "Kirim ke Grup WA"
    | di HP petugas tetap ada. group_id adalah grup tujuan bawaan; perumahan
    | bisa punya grup sendiri lewat tenants.settings.wa_group_id.
    |
    */

    'whatsapp_gateway' => [
        'url' => env('WA_GATEWAY_URL'),
        'token' => env('WA_GATEWAY_TOKEN'),
        'group_id' => env('WA_GROUP_ID'),
        'timeout' => 15,
    ],

    'demo' => [
        'slug' => 'griya-demo',
        'pin' => env('DEMO_PIN', '123456'),
    ],

];
