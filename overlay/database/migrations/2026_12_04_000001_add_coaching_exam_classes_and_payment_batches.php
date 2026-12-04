<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_payments', function (Blueprint $table) {
            $table->string('batch_no', 20)->nullable()->after('receipt_no')->index();
        });

        Schema::table('exams', function (Blueprint $table) {
            $table->json('target_class_ids')->nullable()->after('name');
            $table->decimal('exam_fee', 10, 2)->nullable()->after('pass_pct');
            $table->date('fee_due_date')->nullable()->after('exam_fee');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn(['target_class_ids', 'exam_fee', 'fee_due_date']);
        });

        Schema::table('fee_payments', function (Blueprint $table) {
            $table->dropIndex(['batch_no']);
            $table->dropColumn('batch_no');
        });
    }
};
