<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->unsignedSmallInteger('late_after_minutes')->nullable();
            $table->unsignedSmallInteger('early_leave_threshold_minutes')->nullable();
            $table->string('absent_cutoff_time', 5)->nullable();
            $table->unsignedTinyInteger('min_punches')->nullable();
            $table->unsignedSmallInteger('half_day_minutes')->nullable();
            $table->string('calculation_method', 40)->nullable();
            $table->boolean('is_overnight')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'is_default']);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->foreignId('attendance_shift_id')
                ->nullable()
                ->after('is_active')
                ->constrained('attendance_shifts')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_shift_id');
        });

        Schema::dropIfExists('attendance_shifts');
    }
};
