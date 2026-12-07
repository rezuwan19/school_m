<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('audit_logs', 'actor_name')) {
                $table->string('actor_name', 150)->nullable()->after('user_id');
            }
            if (! Schema::hasColumn('audit_logs', 'actor_email')) {
                $table->string('actor_email', 150)->nullable()->after('actor_name');
            }
            if (! Schema::hasColumn('audit_logs', 'actor_roles')) {
                $table->string('actor_roles', 150)->nullable()->after('actor_email');
            }
            if (! Schema::hasColumn('audit_logs', 'description')) {
                $table->string('description', 255)->nullable()->after('event');
            }
            if (! Schema::hasColumn('audit_logs', 'method')) {
                $table->string('method', 12)->nullable()->after('ip_address');
            }
            if (! Schema::hasColumn('audit_logs', 'url')) {
                $table->string('url', 255)->nullable()->after('method');
            }
            if (! Schema::hasColumn('audit_logs', 'user_agent')) {
                $table->string('user_agent', 255)->nullable()->after('url');
            }

            $table->index('created_at', 'audit_logs_created_at_idx');
            $table->index('actor_roles', 'audit_logs_actor_roles_idx');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_created_at_idx');
            $table->dropIndex('audit_logs_actor_roles_idx');
            $table->dropColumn([
                'actor_name',
                'actor_email',
                'actor_roles',
                'description',
                'method',
                'url',
                'user_agent',
            ]);
        });
    }
};
