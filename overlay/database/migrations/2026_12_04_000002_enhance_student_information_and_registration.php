<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            // Module 1: Personal & Blood Group Information
            $table->string('birth_certificate_no', 60)->nullable()->index()->after('name_bn');
            $table->string('religion', 16)->nullable()->index()->after('gender');
            $table->string('blood_group', 5)->nullable()->index()->after('religion');
            $table->string('blood_hospital_name', 150)->nullable()->after('blood_group');
            $table->date('blood_test_date')->nullable()->after('blood_hospital_name');

            // Module 2: Father's Information
            $table->text('father_nid')->nullable()->after('father_name');
            $table->date('father_dob')->nullable()->after('father_nid');
            $table->string('father_mobile', 25)->nullable()->after('father_dob');
            $table->string('father_occupation', 100)->nullable()->after('father_mobile');
            $table->string('father_email', 150)->nullable()->after('father_occupation');

            // Module 3: Mother's Information
            $table->text('mother_nid')->nullable()->after('mother_name');
            $table->date('mother_dob')->nullable()->after('mother_nid');
            $table->string('mother_mobile', 25)->nullable()->after('mother_dob');
            $table->string('mother_occupation', 100)->nullable()->after('mother_mobile');
            $table->string('mother_email', 150)->nullable()->after('mother_occupation');

            // Module 4: Dynamic Guardian Information
            $table->string('guardian_type', 16)->nullable()->after('guardian_phone');
            $table->string('guardian_name', 150)->nullable()->after('guardian_type');
            $table->string('guardian_relation', 40)->nullable()->after('guardian_name');
            $table->string('guardian_relation_custom', 80)->nullable()->after('guardian_relation');
            $table->text('guardian_nid')->nullable()->after('guardian_relation_custom');
            $table->date('guardian_dob')->nullable()->after('guardian_nid');
            $table->string('guardian_occupation', 100)->nullable()->after('guardian_dob');
            $table->string('guardian_address', 255)->nullable()->after('guardian_occupation');

            // Module 6: Academic Information
            $table->string('admission_no', 40)->nullable()->unique()->after('registration_no');
            $table->string('previous_school', 180)->nullable()->after('admission_no');
            $table->string('previous_class', 50)->nullable()->after('previous_school');
            $table->json('draft_academic')->nullable()->after('previous_class');

            // Module 7: Present & Permanent Address
            $table->json('present_address')->nullable()->after('address');
            $table->boolean('permanent_same_as_present')->default(false)->after('present_address');
            $table->json('permanent_address')->nullable()->after('permanent_same_as_present');

            // Module 8: Emergency Contact Information
            $table->string('emergency_contact_name', 150)->nullable()->after('permanent_address');
            $table->string('emergency_contact_relation', 60)->nullable()->after('emergency_contact_name');
            $table->string('emergency_contact_mobile', 25)->nullable()->after('emergency_contact_relation');
            $table->string('emergency_contact_alt_mobile', 25)->nullable()->after('emergency_contact_mobile');

            // Module 11: Registration Verification Workflow
            $table->string('registration_status', 30)->default('approved')->index()->after('status');
            $table->text('verification_remarks')->nullable()->after('registration_status');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->string('shift', 30)->nullable()->after('study_group_id');
        });

        Schema::create('student_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('doc_type', 40);
            $table->string('disk', 20)->default('local');
            $table->string('file_path', 255);
            $table->string('original_name', 180);
            $table->string('mime_type', 80);
            $table->unsignedInteger('file_size')->default(0);
            $table->string('verification_status', 30)->default('pending')->index();
            $table->string('remarks', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'doc_type']);
        });

        Schema::create('student_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('student_document_id')->nullable()->constrained('student_documents')->nullOnDelete();
            $table->string('target_type', 30); // registration | document
            $table->string('doc_type', 40)->nullable();
            $table->string('action', 40);      // submitted, under_review, approved, rejected, correction_required
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('remarks')->nullable();
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['student_id', 'created_at']);
        });

        Schema::create('student_field_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('field_key', 60);
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_mandatory')->default(false);
            $table->boolean('is_editable')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['academic_year_id', 'field_key']);
        });

        Schema::create('student_field_config_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('action', 40);
            $table->string('summary', 255);
            $table->json('snapshot')->nullable();
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['academic_year_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_field_config_logs');
        Schema::dropIfExists('student_field_configs');
        Schema::dropIfExists('student_verifications');
        Schema::dropIfExists('student_documents');

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn('shift');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn([
                'birth_certificate_no', 'religion', 'blood_group', 'blood_hospital_name', 'blood_test_date',
                'father_nid', 'father_dob', 'father_mobile', 'father_occupation', 'father_email',
                'mother_nid', 'mother_dob', 'mother_mobile', 'mother_occupation', 'mother_email',
                'guardian_type', 'guardian_name', 'guardian_relation', 'guardian_relation_custom',
                'guardian_nid', 'guardian_dob', 'guardian_occupation', 'guardian_address',
                'admission_no', 'previous_school', 'previous_class', 'draft_academic',
                'present_address', 'permanent_same_as_present', 'permanent_address',
                'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_mobile', 'emergency_contact_alt_mobile',
                'registration_status', 'verification_remarks',
            ]);
        });
    }
};
