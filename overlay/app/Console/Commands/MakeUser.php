<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeUser extends Command
{
    protected $signature = 'sms:make-user {email} {name} {role : super_admin|principal|head_teacher|accountant|teacher|attendance_scanner} {--password= : asked if omitted}';
    protected $description = 'Create a staff user (accountant, principal, ...). For teachers use "New teacher" in the web app.';

    public function handle(): int
    {
        $role = $this->argument('role');
        if (! in_array($role, ['super_admin', 'principal', 'head_teacher', 'accountant', 'teacher', 'attendance_scanner'], true)) {
            $this->error('Role must be one of: super_admin, principal, head_teacher, accountant, teacher, attendance_scanner');

            return self::FAILURE;
        }
        $password = $this->option('password') ?: $this->secret('Password (8+ characters)');
        if (strlen((string) $password) < 8) {
            $this->error('The password must be at least 8 characters.');

            return self::FAILURE;
        }
        if (User::where('email', $this->argument('email'))->exists()) {
            $this->error('A user with this email already exists.');

            return self::FAILURE;
        }
        $u = User::create(['name' => $this->argument('name'), 'email' => $this->argument('email'), 'password' => $password, 'is_active' => true]);
        $u->assignRole($role);
        $this->info("Created: {$u->email} ({$role})");

        return self::SUCCESS;
    }
}
