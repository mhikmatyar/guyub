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
        // Periode penghunian. Saldo iuran melekat di sini (pada penghuni), bukan pada rumah.
        Schema::create('occupancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('house_id')->constrained()->cascadeOnDelete();
            $table->string('resident_name');
            $table->string('phone', 20)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->bigInteger('opening_balance')->default(0);
            $table->string('opening_note')->nullable();
            $table->timestamps();

            $table->index(['house_id', 'starts_on', 'ends_on']);
            $table->index(['tenant_id', 'starts_on', 'ends_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('occupancies');
    }
};
