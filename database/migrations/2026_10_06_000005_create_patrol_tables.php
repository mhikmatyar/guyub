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
        // Periode jadwal ronda (rotasi 3 bulanan).
        Schema::create('patrol_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'starts_on', 'ends_on']);
        });

        // Kelompok ronda: satu akun bersama (kelompok + PIN), satu hari tugas per periode.
        Schema::create('patrol_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patrol_period_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->unsignedTinyInteger('weekday'); // 0 = Minggu .. 6 = Sabtu
            $table->string('pin_hash');
            $table->string('display_name');
            $table->timestamps();

            $table->unique(['patrol_period_id', 'weekday']);
            $table->unique(['patrol_period_id', 'number']);
        });

        Schema::create('patrol_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patrol_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->timestamps();
        });

        // Satu baris = satu malam. `date` = tanggal malam dimulainya ronda.
        Schema::create('patrol_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('patrol_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('status', ['open', 'submitted', 'confirmed', 'no_session'])->default('open');
            $table->unsignedBigInteger('recorded_total')->default(0);
            $table->unsignedBigInteger('received_amount')->nullable();
            $table->bigInteger('difference')->nullable();
            $table->string('difference_note')->nullable();
            $table->string('no_session_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            // Foreign key ke cash_transactions ditambahkan di migrasi tabel kas.
            $table->unsignedBigInteger('cash_transaction_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'date']);
        });

        Schema::create('session_attendances', function (Blueprint $table) {
            $table->foreignId('patrol_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patrol_member_id')->constrained()->cascadeOnDelete();

            $table->primary(['patrol_session_id', 'patrol_member_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('session_attendances');
        Schema::dropIfExists('patrol_sessions');
        Schema::dropIfExists('patrol_members');
        Schema::dropIfExists('patrol_groups');
        Schema::dropIfExists('patrol_periods');
    }
};
