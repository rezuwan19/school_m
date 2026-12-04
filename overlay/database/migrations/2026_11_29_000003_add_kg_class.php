<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** v0.1.2: স্কুল KG থেকে ১০ম পর্যন্ত, তাই KG ক্লাস (লেভেল ০) ও তার ডিফল্ট সেকশন "A" যোগ করা। আগে থেকে থাকলে কিছু বদলায় না। */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        if (! DB::table('school_classes')->where('name', 'KG')->exists()) {
            DB::table('school_classes')->insert(['name' => 'KG', 'name_bn' => 'কেজি', 'numeric_level' => 0, 'created_at' => $now, 'updated_at' => $now]);
        }
        $id = DB::table('school_classes')->where('name', 'KG')->value('id');
        if (! DB::table('sections')->where('school_class_id', $id)->where('name', 'A')->exists()) {
            DB::table('sections')->insert(['school_class_id' => $id, 'name' => 'A', 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // ইচ্ছাকৃতভাবে খালি: KG-তে শিক্ষার্থী/ইনভয়েস থাকতে পারে, তাই মোছা হয় না।
    }
};
