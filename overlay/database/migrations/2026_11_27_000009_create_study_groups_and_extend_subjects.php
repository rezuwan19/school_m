<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();                 // SCIENCE, ARTS, COMMERCE
            $table->string('name_bn', 50)->nullable();            // বিজ্ঞান, মানবিক, ব্যবসায় শিক্ষা
            $table->unsignedTinyInteger('main_optional_count')->default(1); // ঐচ্ছিক বিষয়ের মধ্যে ঠিক কয়টি Main
            $table->unsignedTinyInteger('max_fourth_count')->default(1);    // ৪র্থ/Optional সর্বোচ্চ কয়টি
            $table->timestamps();
        });

        Schema::table('subjects', function (Blueprint $table) {
            // null = সব গ্রুপের জন্য (পুরনো সিস্টেমের "ALL")
            $table->foreignId('study_group_id')->nullable()->after('code')->constrained('study_groups')->nullOnDelete();
            // mandatory | choice (Main বা ৪র্থ বাছাই) | additional (শুধু ৪র্থ) | assess (ধারাবাহিক মূল্যায়ন)
            $table->string('kind', 20)->default('mandatory')->after('study_group_id');
            // একই pair key-র পত্র (যেমন BANGLA = ১ম+২য়) ফলাফলে একটি বিষয় ধরা হয়
            $table->string('pair_key', 50)->nullable()->after('kind');
            // বোর্ডের পূর্ণমান (প্রতিটি পরীক্ষার সেটআপে আলাদাভাবে বদলানো যায়)
            $table->decimal('board_cq', 6, 2)->default(70);
            $table->decimal('board_mcq', 6, 2)->default(30);
            $table->decimal('board_practical', 6, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('study_group_id');
            $table->dropColumn(['kind', 'pair_key', 'board_cq', 'board_mcq', 'board_practical']);
        });
        Schema::dropIfExists('study_groups');
    }
};
