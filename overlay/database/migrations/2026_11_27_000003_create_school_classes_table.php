<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();       // Class 10
            $table->string('name_bn', 50)->nullable();  // দশম শ্রেণি
            $table->unsignedTinyInteger('numeric_level'); // প্রমোশন/সাজানোর জন্য (১-১০)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_classes');
    }
};
