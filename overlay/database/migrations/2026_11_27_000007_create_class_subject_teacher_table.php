<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // কোন বছরে, কোন সেকশনে, কোন সাবজেক্ট কোন টিচার পড়াবেন।
        // একই টিচার ভিন্ন সেকশন/ক্লাসে ভিন্ন সাবজেক্ট পড়াতে পারবেন।
        Schema::create('class_subject_teacher', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['academic_year_id', 'section_id', 'subject_id'], 'cst_year_section_subject_unique');
            $table->index('teacher_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_subject_teacher');
    }
};
