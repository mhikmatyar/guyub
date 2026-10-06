<?php

// Pesan validasi bahasa Indonesia. Hanya aturan yang dipakai aplikasi yang diterjemahkan;
// aturan lain jatuh ke bahasa Inggris bawaan Laravel. Tambahkan di sini saat memakai aturan baru.

return [

    'accepted' => ':Attribute harus disetujui.',
    'boolean' => ':Attribute harus berupa ya atau tidak.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'date' => ':Attribute bukan tanggal yang benar.',
    'date_format' => ':Attribute harus berformat :format.',
    'after' => ':Attribute harus setelah :date.',
    'after_or_equal' => ':Attribute tidak boleh sebelum :date.',
    'before' => ':Attribute harus sebelum :date.',
    'before_or_equal' => ':Attribute tidak boleh setelah :date.',
    'digits' => ':Attribute harus :digits angka.',
    'digits_between' => ':Attribute harus :min sampai :max angka.',
    'distinct' => ':Attribute tidak boleh ada yang sama.',
    'exists' => ':Attribute yang dipilih tidak ditemukan.',
    'file' => ':Attribute harus berupa berkas.',
    'image' => ':Attribute harus berupa gambar.',
    'in' => ':Attribute yang dipilih tidak tersedia.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'mimes' => ':Attribute harus berjenis: :values.',
    'numeric' => ':Attribute harus berupa angka.',
    'regex' => 'Format :attribute tidak benar.',
    'required' => ':Attribute wajib diisi.',
    'required_if' => ':Attribute wajib diisi.',
    'required_unless' => ':Attribute wajib diisi.',
    'required_with' => ':Attribute wajib diisi.',
    'string' => ':Attribute harus berupa teks.',
    'unique' => ':Attribute sudah dipakai.',
    'uuid' => ':Attribute tidak benar.',

    'max' => [
        'array' => ':Attribute paling banyak :max pilihan.',
        'file' => 'Ukuran :attribute paling besar :max KB.',
        'numeric' => ':Attribute paling besar :max.',
        'string' => ':Attribute paling panjang :max huruf.',
    ],
    'min' => [
        'array' => ':Attribute paling sedikit :min pilihan.',
        'file' => 'Ukuran :attribute paling kecil :min KB.',
        'numeric' => ':Attribute paling kecil :min.',
        'string' => ':Attribute paling pendek :min huruf.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Nama kolom di pesan
    |--------------------------------------------------------------------------
    */

    'attributes' => [
        'phone' => 'nomor HP',
        'pin' => 'PIN',
        'name' => 'nama',
    ],

];
