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
        // Tarif berlaku pada suatu tanggal = baris dengan effective_from terbesar yang ≤ tanggal itu.
        Schema::create('dues_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dues_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['dues_type_id', 'effective_from']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dues_rates');
    }
};
