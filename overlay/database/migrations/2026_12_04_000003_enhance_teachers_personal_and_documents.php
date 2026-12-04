<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('name_bn', 150)->nullable()->after('employee_no');
            $table->text('nid_no')->nullable()->after('phone');
            $table->string('birth_certificate_no', 60)->nullable()->index()->after('nid_no');
            $table->date('date_of_birth')->nullable()->after('birth_certificate_no');
            $table->string('gender', 16)->nullable()->after('date_of_birth');
            $table->string('religion', 16)->nullable()->after('gender');
            $table->string('blood_group', 5)->nullable()->after('religion');
            $table->string('father_name', 150)->nullable()->after('blood_group');
            $table->string('mother_name', 150)->nullable()->after('father_name');
            $table->string('marital_status', 20)->nullable()->after('mother_name');
            $table->string('qualification', 150)->nullable()->after('marital_status');
            $table->string('photo_path', 255)->nullable()->after('qualification');

            $table->json('present_address')->nullable()->after('photo_path');
            $table->boolean('permanent_same_as_present')->default(false)->after('present_address');
            $table->json('permanent_address')->nullable()->after('permanent_same_as_present');

            $table->string('emergency_contact_name', 150)->nullable()->after('permanent_address');
            $table->string('emergency_contact_relation', 60)->nullable()->after('emergency_contact_name');
            $table->string('emergency_contact_mobile', 25)->nullable()->after('emergency_contact_relation');
            $table->string('emergency_contact_alt_mobile', 25)->nullable()->after('emergency_contact_mobile');
        });

        Schema::create('teacher_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('doc_type', 40);
            $table->string('disk', 20)->default('local');
            $table->string('file_path', 255);
            $table->string('original_name', 180);
            $table->string('mime_type', 80);
            $table->unsignedInteger('file_size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['teacher_id', 'doc_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_documents');

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn([
                'name_bn', 'nid_no', 'birth_certificate_no', 'date_of_birth', 'gender',
                'religion', 'blood_group', 'father_name', 'mother_name', 'marital_status',
                'qualification', 'photo_path', 'present_address', 'permanent_same_as_present',
                'permanent_address', 'emergency_contact_name', 'emergency_contact_relation',
                'emergency_contact_mobile', 'emergency_contact_alt_mobile',
            ]);
        });
    }
};
