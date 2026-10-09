<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Alamat (slug) lama perumahan setelah diganti admin. Alamat lama dialihkan ke alamat
        // baru dan tidak bisa dipakai perumahan lain, supaya tautan yang sudah tersebar tetap aman.
        Schema::create('tenant_slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_slug_redirects');
    }
};
