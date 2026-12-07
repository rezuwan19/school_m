<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('fee_payments', 'received_account')) {
                $table->string('received_account', 120)->nullable()->after('method');
            }
            if (! Schema::hasColumn('fee_payments', 'transaction_ref')) {
                $table->string('transaction_ref', 100)->nullable()->after('received_account');
            }
            if (! Schema::hasColumn('fee_payments', 'payer_phone')) {
                $table->string('payer_phone', 30)->nullable()->after('transaction_ref');
            }
        });
    }

    public function down(): void
    {
        $cols = array_values(array_filter(
            ['received_account', 'transaction_ref', 'payer_phone'],
            fn (string $col) => Schema::hasColumn('fee_payments', $col)
        ));

        if ($cols !== []) {
            Schema::table('fee_payments', function (Blueprint $table) use ($cols) {
                $table->dropColumn($cols);
            });
        }
    }
};
