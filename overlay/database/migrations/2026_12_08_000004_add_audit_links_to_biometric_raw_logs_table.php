<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('biometric_raw_logs', function (Blueprint $table) {
            $table->foreignId('attendance_id')
                ->nullable()
                ->after('biometric_user_mapping_id')
                ->constrained('attendances')
                ->nullOnDelete();
            $table->dateTime('processed_at')
                ->nullable()
                ->after('processing_status');
        });
    }

    public function down(): void
    {
        Schema::table('biometric_raw_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_id');
            $table->dropColumn('processed_at');
        });
    }
};
