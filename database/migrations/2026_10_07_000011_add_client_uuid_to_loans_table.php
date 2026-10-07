<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * UUID dari form "Catat Pinjaman": kiriman ulang dengan UUID yang sama (klik ganda)
     * tidak membuat pinjaman kedua.
     */
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->unique()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropUnique(['client_uuid']);
            $table->dropColumn('client_uuid');
        });
    }
};
