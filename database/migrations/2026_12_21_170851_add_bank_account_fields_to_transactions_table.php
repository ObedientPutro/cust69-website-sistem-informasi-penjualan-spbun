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
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('bank_account_id')
                ->nullable()
                ->after('payment_method')
                ->constrained('bank_accounts')
                ->restrictOnDelete();

            $table->timestamp('transfer_checked_at')
                ->nullable()
                ->after('payment_proof');

            $table->foreignId('transfer_checked_by')
                ->nullable()
                ->after('transfer_checked_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->index(['payment_method', 'transaction_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['bank_account_id']);
            $table->dropForeign(['transfer_checked_by']);

            $table->dropIndex(['payment_method', 'transaction_date']);

            $table->dropColumn([
                'bank_account_id',
                'transfer_checked_at',
                'transfer_checked_by',
            ]);
        });
    }
};
