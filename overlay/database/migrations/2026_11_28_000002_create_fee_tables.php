<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);                       // Tuition Jan, Exam fee ...
            $table->decimal('amount', 10, 2);
            $table->date('due_date');
            $table->decimal('late_fee_charged', 10, 2)->default(0); // দেরির ফি: কখনো কমে না, পেমেন্ট/ওয়েভারের সময় জমা হয়
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('due_date');
        });

        Schema::create('fee_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('method', 20)->default('cash');
            $table->string('receipt_no', 20)->unique();
            $table->timestamp('paid_at');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('fee_waivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('reason');
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_waivers');
        Schema::dropIfExists('fee_payments');
        Schema::dropIfExists('fee_invoices');
    }
};
