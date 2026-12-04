<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);                              // অর্ধবার্ষিক, বার্ষিক, মডেল টেস্ট
            $table->decimal('pass_pct', 5, 2)->nullable();            // null = সাধারণ নিয়মের পাস %
            $table->boolean('is_visible')->default(false);            // শিক্ষার্থীর রেজাল্ট সার্চে দেখাবে কি না
            $table->timestamps();

            $table->unique(['academic_year_id', 'name']);
        });

        // এই পরীক্ষায় কোন বিষয় আছে, প্রতিটি অংশের পূর্ণমান (0 = অংশটি নেই), এবং প্রকাশিত কি না
        Schema::create('exam_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_included')->default(true);
            $table->decimal('cq', 6, 2)->default(0);
            $table->decimal('mcq', 6, 2)->default(0);
            $table->decimal('practical', 6, 2)->default(0);
            $table->timestamp('published_at')->nullable();            // বিষয়ভিত্তিক ধাপে ধাপে প্রকাশ
            $table->timestamps();

            $table->unique(['exam_id', 'subject_id']);
        });

        Schema::create('marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->decimal('cq', 6, 2)->nullable();                  // null = এখনো ইনপুট হয়নি
            $table->decimal('mcq', 6, 2)->nullable();
            $table->decimal('practical', 6, 2)->nullable();
            $table->boolean('is_absent')->default(false);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['enrollment_id', 'exam_id', 'subject_id']);
            $table->index(['exam_id', 'subject_id']);
        });

        // সাধারণ গ্রেড স্কেল (সব পরীক্ষার জন্য)
        Schema::create('grade_scales', function (Blueprint $table) {
            $table->id();
            $table->decimal('min_percent', 5, 2)->unique();
            $table->string('grade', 5);
            $table->decimal('point', 3, 2);
            $table->timestamps();
        });

        // কোনো পরীক্ষার নিজস্ব গ্রেড স্কেল (থাকলে সাধারণটির বদলে এটি ব্যবহার হয়)
        Schema::create('exam_grade_scales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->decimal('min_percent', 5, 2);
            $table->string('grade', 5);
            $table->decimal('point', 3, 2);
            $table->timestamps();

            $table->unique(['exam_id', 'min_percent']);
        });

        // সাধারণ কী-ভ্যালু সেটিংস (ফলাফলের নিয়ম, স্কুলের নাম/EIIN, বোর্ড, রেজাল্ট সার্চ কী ইত্যাদি)
        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('exam_grade_scales');
        Schema::dropIfExists('grade_scales');
        Schema::dropIfExists('marks');
        Schema::dropIfExists('exam_subjects');
        Schema::dropIfExists('exams');
    }
};
