<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')
                ->constrained('teachers')
                ->cascadeOnDelete();
            $table->date('leave_date');
            $table->string('leave_type', 30)->default('casual');
            $table->string('reason', 255)->nullable();
            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['teacher_id', 'leave_date']);
            $table->index('leave_date');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->dateTime('check_in_at')->nullable()->change();
            $table->string('status', 24)->change();
            $table->string('source', 20)->default('scan')->change();

            $table->foreignId('shift_id')
                ->nullable()
                ->after('scanned_by')
                ->constrained('attendance_shifts')
                ->nullOnDelete();
            $table->dateTime('first_punch_at')->nullable()->after('shift_id');
            $table->dateTime('last_punch_at')->nullable()->after('first_punch_at');
            $table->unsignedSmallInteger('punch_count')->default(0)->after('last_punch_at');
            $table->unsignedSmallInteger('break_minutes')->default(0)->after('punch_count');
            $table->unsignedSmallInteger('worked_minutes')->default(0)->after('break_minutes');
            $table->unsignedSmallInteger('overtime_minutes')->default(0)->after('worked_minutes');
            $table->boolean('is_late')->default(false)->after('overtime_minutes');
            $table->unsignedSmallInteger('late_minutes')->default(0)->after('is_late');
            $table->boolean('is_early_leave')->default(false)->after('late_minutes');
            $table->unsignedSmallInteger('early_leave_minutes')->default(0)->after('is_early_leave');
            $table->boolean('is_half_day')->default(false)->after('early_leave_minutes');
            $table->boolean('is_incomplete_punch')->default(false)->after('is_half_day');
            $table->boolean('is_manual_override')->default(false)->after('is_incomplete_punch');
            $table->string('override_note', 255)->nullable()->after('is_manual_override');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shift_id');
            $table->dropColumn([
                'first_punch_at',
                'last_punch_at',
                'punch_count',
                'break_minutes',
                'worked_minutes',
                'overtime_minutes',
                'is_late',
                'late_minutes',
                'is_early_leave',
                'early_leave_minutes',
                'is_half_day',
                'is_incomplete_punch',
                'is_manual_override',
                'override_note',
            ]);
        });

        Schema::dropIfExists('teacher_leaves');
    }
};
