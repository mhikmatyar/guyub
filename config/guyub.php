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

    'demo' => [
        'slug' => 'griya-demo',
        'pin' => env('DEMO_PIN', '123456'),
    ],

];
