<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // কখনো কমে না, কখনো পুনর্ব্যবহার হয় না: একবার দেওয়া নম্বর চিরস্থায়ীভাবে ব্যয় হয়ে যায়
        Schema::create('uid_sequences', function (Blueprint $table) {
            $table->string('prefix', 5)->primary();          // S = student, T = teacher, R = receipt
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::table('students', function (Blueprint $table) {
            $table->string('uid', 20)->nullable()->unique()->after('id');
            $table->date('admitted_on')->nullable();
            $table->date('left_on')->nullable();
            $table->string('status', 20)->default('active'); // active | left | graduated
            $table->string('guardian_phone', 20)->nullable();
            $table->string('address')->nullable();
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->string('uid', 20)->nullable()->unique()->after('id');
            $table->date('left_on')->nullable();
            $table->string('status', 20)->default('active'); // active | left
        });

        // পূর্ণ ইতিহাস: ভর্তি, ক্লাস/রোল পরিবর্তন, ছেড়ে যাওয়া, ফিরে আসা ইত্যাদি
        Schema::create('person_events', function (Blueprint $table) {
            $table->id();
            $table->string('person_type', 10);               // student | teacher
            $table->unsignedBigInteger('person_id');
            $table->string('event', 40);
            $table->date('occurred_on');
            $table->json('details')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['person_type', 'person_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_events');
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropUnique(['uid']);
            $table->dropColumn(['uid', 'left_on', 'status']);
        });
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['uid']);
            $table->dropColumn(['uid', 'admitted_on', 'left_on', 'status', 'guardian_phone', 'address']);
        });
        Schema::dropIfExists('uid_sequences');
    }
};
