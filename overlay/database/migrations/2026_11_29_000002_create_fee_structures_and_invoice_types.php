<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v0.1.2: ক্লাসভিত্তিক ফির তালিকা (fee_structures) + ইনভয়েসে ফির ধরন (fee_type) ও পিরিয়ড (period)।
 * (enrollment, fee_type, period) ইউনিক: একই মাসের বেতন দুইবার তৈরি হবে না। period খালি (NULL) থাকলে বাধা নেই (কাস্টম ইনভয়েস)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->string('fee_type', 20);                  // monthly | admission | exam | session
            $table->decimal('amount', 10, 2);
            $table->timestamps();

            $table->unique(['academic_year_id', 'school_class_id', 'fee_type'], 'fee_structures_unique');
        });

        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->string('fee_type', 20)->default('other');   // monthly | admission | exam | session | other
            $table->string('period', 60)->nullable();           // monthly: 2027-01 | exam: নাম | session: বছর | admission: admission
            $table->unique(['enrollment_id', 'fee_type', 'period'], 'fee_invoices_period_unique');
            $table->index(['fee_type', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->dropUnique('fee_invoices_period_unique');
            $table->dropIndex(['fee_type', 'due_date']);
            $table->dropColumn(['fee_type', 'period']);
        });
        Schema::dropIfExists('fee_structures');
    }
};
