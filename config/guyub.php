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

    'demo' => [
        'slug' => 'griya-demo',
        'pin' => env('DEMO_PIN', '123456'),
    ],

];
