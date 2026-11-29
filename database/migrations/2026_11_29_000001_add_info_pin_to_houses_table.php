<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// PIN cek rumah untuk warga (PRD F-12): hanya hash yang disimpan; PIN asli hanya ditampilkan sekali ke pengurus.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('houses', function (Blueprint $table): void {
            $table->string('info_pin_hash')->nullable()->after('notes');
            $table->timestamp('info_pin_set_at')->nullable()->after('info_pin_hash');
        });
    }

    public function down(): void
    {
        Schema::table('houses', function (Blueprint $table): void {
            $table->dropColumn(['info_pin_hash', 'info_pin_set_at']);
        });
    }
};
