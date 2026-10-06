<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        // Pinjaman antar kas. Sisa = principal − total cicilan (cash_transactions jenis loan_repayment).
        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('lender_name');
            $table->string('purpose');
            $table->foreignId('purpose_category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->unsignedBigInteger('principal');
            $table->date('borrowed_on');
            $table->boolean('disbursed_to_cash')->default(false);
            $table->enum('status', ['active', 'paid'])->default('active');
            $table->text('note')->nullable();
            $table->timestamps();
        });

        // Buku kas. Saldo kas = Σ masuk − Σ keluar (termasuk opening_balance).
        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->enum('direction', ['in', 'out']);
            $table->unsignedBigInteger('amount');
            $table->enum('kind', [
                'opening_balance',
                'patrol_deposit',
                'direct_deposit',
                'expense',
                'loan_disbursement',
                'loan_repayment',
                'correction',
            ]);
            $table->foreignId('expense_category_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('loan_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('patrol_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('contribution_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description');
            $table->string('receipt_path')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'date']);
            $table->index(['tenant_id', 'kind', 'date']);
        });

        // Nominal kas selalu > 0; arah ditentukan kolom direction.
        DB::statement('ALTER TABLE cash_transactions ADD CONSTRAINT cash_transactions_amount_positive CHECK (amount > 0)');

        Schema::table('patrol_sessions', function (Blueprint $table) {
            $table->foreign('cash_transaction_id')->references('id')->on('cash_transactions')->nullOnDelete();
        });

        Schema::create('book_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7); // YYYY-MM
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at');
            $table->timestamp('revised_at')->nullable();
            $table->json('snapshot');
            $table->timestamps();

            $table->unique(['tenant_id', 'month']);
        });

        // Catatan kebijakan alokasi dana (mis. ±80% untuk fasum); riwayat = baris-baris lama.
        Schema::create('policy_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->date('effective_from');
            $table->timestamps();

            $table->index(['tenant_id', 'effective_from']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('policy_notes');
        Schema::dropIfExists('book_closings');

        Schema::table('patrol_sessions', function (Blueprint $table) {
            $table->dropForeign(['cash_transaction_id']);
        });

        Schema::dropIfExists('cash_transactions');
        Schema::dropIfExists('loans');
        Schema::dropIfExists('expense_categories');
    }
};
