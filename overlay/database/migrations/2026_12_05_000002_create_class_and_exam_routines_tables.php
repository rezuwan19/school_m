<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_routines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->string('day_of_week', 8);
            $table->unsignedTinyInteger('period_no')->default(1);
            $table->string('slot_type', 24)->default('class');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('custom_label', 120)->nullable();
            $table->foreignId('teacher_id')->nullable()->constrained()->nullOnDelete();
            $table->string('room_no', 40)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['academic_year_id', 'section_id', 'day_of_week']);
            $table->index(['academic_year_id', 'teacher_id', 'day_of_week']);
        });

        Schema::create('exam_routines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('custom_subject', 120)->nullable();
            $table->date('exam_date');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->string('room_no', 60)->nullable();
            $table->string('instructions', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['exam_id', 'school_class_id', 'exam_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_routines');
        Schema::dropIfExists('class_routines');
    }
};
