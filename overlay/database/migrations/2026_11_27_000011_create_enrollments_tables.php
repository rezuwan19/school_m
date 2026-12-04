<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // একজন শিক্ষার্থী একটি শিক্ষাবর্ষে কোন সেকশনে, কোন রোলে, কোন গ্রুপে
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->foreignId('study_group_id')->nullable()->constrained('study_groups')->nullOnDelete();
            $table->unsignedInteger('roll_no');
            $table->string('student_type', 20)->default('regular');   // regular | irregular
            $table->string('serial_no', 20)->nullable();              // অ্যাডমিট কার্ডের সিরিয়াল
            $table->string('status', 20)->default('active');          // active | promoted | transferred | graduated
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id']);
            $table->unique(['academic_year_id', 'section_id', 'roll_no']);
        });

        // শুধু বাছাই করা বিষয় (Main/Optional)। বাধ্যতামূলক বিষয় গ্রুপ থেকে নিজে থেকে আসে।
        Schema::create('enrollment_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10);                               // main | optional
            $table->timestamps();

            $table->unique(['enrollment_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_subjects');
        Schema::dropIfExists('enrollments');
    }
};
