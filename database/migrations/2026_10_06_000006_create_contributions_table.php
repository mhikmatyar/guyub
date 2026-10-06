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
        // Setoran per penghuni. Nilai 0 = wadah kosong (tetap dicatat).
        Schema::create('contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('occupancy_id')->constrained()->restrictOnDelete();
            $table->foreignId('house_id')->constrained()->restrictOnDelete();
            $table->foreignId('dues_type_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('amount');
            $table->enum('source', ['patrol', 'direct', 'correction']);
            $table->foreignId('patrol_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->uuid('client_uuid')->nullable()->unique();
            $table->string('note')->nullable();
            $table->nullableMorphs('recorded_by');
            $table->timestamps();

            // Satu catatan per rumah per sesi ronda. Setoran langsung (patrol_session_id null) tidak dibatasi.
            $table->unique(['patrol_session_id', 'house_id']);
            $table->index(['tenant_id', 'occupancy_id', 'date']);
            $table->index(['tenant_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contributions');
    }
};
