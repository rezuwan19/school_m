<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('staff_category', 24)->default('teacher')->after('employee_no');
            $table->foreignId('primary_subject_id')->nullable()->after('qualification')->constrained('subjects')->nullOnDelete();
            $table->string('specialist_note', 120)->nullable()->after('primary_subject_id');
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->string('display_label', 100)->nullable()->after('guard_name');
            $table->string('subtitle', 200)->nullable()->after('display_label');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['display_label', 'subtitle']);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('primary_subject_id');
            $table->dropColumn(['staff_category', 'specialist_note']);
        });
    }
};
