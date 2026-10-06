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
        // Anggota yang pernah hadir di sesi ronda tidak dihapus sungguhan,
        // supaya catatan kehadiran (session_attendances) tetap utuh.
        Schema::table('patrol_members', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patrol_members', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
