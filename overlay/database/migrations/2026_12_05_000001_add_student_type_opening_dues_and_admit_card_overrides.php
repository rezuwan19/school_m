<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('student_type', 16)->default('new')->after('status');
            $table->string('session_fee_status', 24)->default('applicable')->after('student_type');
        });

        Schema::create('opening_due_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('due_months')->default(0);
            $table->decimal('estimated_amount', 10, 2)->default(0);
            $table->decimal('accountant_verified_amount', 10, 2)->nullable();
            $table->text('accountant_note')->nullable();
            $table->foreignId('accountant_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accountant_submitted_at')->nullable();
            $table->text('head_remarks')->nullable();
            $table->foreignId('head_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('head_reviewed_at')->nullable();
            $table->string('status', 32)->default('pending_accountant');
            $table->foreignId('fee_invoice_id')->nullable()->constrained('fee_invoices')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('admit_card_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('request_reason');
            $table->decimal('due_snapshot', 10, 2)->default(0);
            $table->string('status', 24)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_remarks')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'exam_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admit_card_overrides');
        Schema::dropIfExists('opening_due_requests');

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['student_type', 'session_fee_status']);
        });
    }
};
