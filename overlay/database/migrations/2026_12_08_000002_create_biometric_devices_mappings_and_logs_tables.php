<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('serial_number', 64)->unique();
            $table->string('model', 80)->default('ZKTeco SenseFace 2A');
            $table->string('location', 120)->nullable();
            $table->string('protocol_mode', 20)->default('ta_push');
            $table->string('push_token', 120)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('firmware_version', 80)->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index('is_enabled');
        });

        Schema::create('biometric_device_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('biometric_device_id')
                ->nullable()
                ->constrained('biometric_devices')
                ->nullOnDelete();
            $table->string('serial_number', 64)->index();
            $table->string('endpoint', 80);
            $table->string('method', 10);
            $table->string('ip_address', 45)->nullable();
            $table->unsignedSmallInteger('http_status');
            $table->string('summary', 255)->nullable();
            $table->text('payload_excerpt')->nullable();
            $table->string('error_message', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('biometric_user_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('biometric_device_id')
                ->nullable()
                ->constrained('biometric_devices')
                ->cascadeOnDelete();
            $table->string('scope_key', 40);
            $table->string('device_user_id', 64);
            $table->foreignId('teacher_id')
                ->constrained('teachers')
                ->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['scope_key', 'device_user_id'], 'biometric_map_scope_user_unique');
            $table->unique(['scope_key', 'teacher_id'], 'biometric_map_scope_teacher_unique');
            $table->index('device_user_id');
        });

        Schema::create('biometric_raw_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('biometric_device_id')
                ->nullable()
                ->constrained('biometric_devices')
                ->nullOnDelete();
            $table->string('serial_number', 64)->index();
            $table->string('device_user_id', 64)->index();
            $table->foreignId('teacher_id')
                ->nullable()
                ->constrained('teachers')
                ->nullOnDelete();
            $table->foreignId('biometric_user_mapping_id')
                ->nullable()
                ->constrained('biometric_user_mappings')
                ->nullOnDelete();
            $table->dateTime('punched_at')->index();
            $table->dateTime('received_at');
            $table->string('punch_state', 16)->nullable();
            $table->string('verify_mode', 16)->nullable();
            $table->string('work_code', 32)->nullable();
            $table->string('raw_line', 500);
            $table->string('payload_hash', 64)->unique();
            $table->string('processing_status', 24)->default('pending')->index();
            $table->string('error_message', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['teacher_id', 'punched_at'], 'biometric_raw_teacher_punched_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_raw_logs');
        Schema::dropIfExists('biometric_user_mappings');
        Schema::dropIfExists('biometric_device_logs');
        Schema::dropIfExists('biometric_devices');
    }
};
