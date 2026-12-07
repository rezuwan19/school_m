<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherPasswordAndLoginTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class] as $seeder) {
            $this->seed($seeder);
        }

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@school.test',
            'password' => 'AdminPass123!',
            'is_active' => true,
        ]);
        $this->superAdmin->assignRole('super_admin');
    }

    public function test_create_teacher_without_password_admin_reset_multi_identifier_login_and_self_password_change(): void
    {
        // 1a. Admin creates teacher WITHOUT password WITH phone -> default password is their phone number!
        $res = $this->actingAs($this->superAdmin)->post(route('teachers.store'), [
            'name' => 'MD TEST TEACHER',
            'employee_no' => '10999',
            'phone' => '01799887766',
            'role' => 'teacher',
        ]);

        $res->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('generated_credentials');
        $cred = session('generated_credentials');
        $this->assertSame('01799887766', $cred['password']);

        $teacher = Teacher::where('employee_no', '10999')->with('user')->firstOrFail();
        $this->assertTrue(Hash::check('01799887766', $teacher->user->password));

        // 1b. Admin creates staff WITHOUT password AND WITHOUT phone -> default password is '12345678'!
        $resNoPhone = $this->actingAs($this->superAdmin)->post(route('teachers.store'), [
            'name' => 'NO PHONE STAFF',
            'employee_no' => '11000',
            'role' => 'peon',
        ]);
        $resNoPhone->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('generated_credentials');
        $this->assertSame(
            \App\Http\Controllers\TeacherController::DEFAULT_FALLBACK_PASSWORD,
            session('generated_credentials')['password']
        );
        $noPhoneStaff = Teacher::where('employee_no', '11000')->with('user')->firstOrFail();
        $this->assertTrue(Hash::check('12345678', $noPhoneStaff->user->password));

        // 2. Admin uses 1-click "Forgot / Generate Random Password" (mode=auto), then "Reset to Default" (mode=default)
        $resetAuto = $this->actingAs($this->superAdmin)->post(route('teachers.reset_password', $teacher->uid), [
            'mode' => 'auto',
        ]);
        $resetAuto->assertRedirect(route('teachers.show', $teacher->uid))->assertSessionHas('generated_credentials');
        $autoPw = session('generated_credentials')['password'];
        $this->assertTrue(Hash::check($autoPw, $teacher->user->fresh()->password));

        $resetDefault = $this->actingAs($this->superAdmin)->post(route('teachers.reset_password', $teacher->uid), [
            'mode' => 'default',
        ]);
        $resetDefault->assertRedirect(route('teachers.show', $teacher->uid));
        $this->assertTrue(Hash::check('01799887766', $teacher->user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'teacher.password_reset',
            'auditable_id' => $teacher->id,
        ]);

        // 3. Admin sets a custom password from Admin Panel (mode=custom)
        $this->actingAs($this->superAdmin)->post(route('teachers.reset_password', $teacher->uid), [
            'mode' => 'custom',
            'new_password' => 'GivenByAdmin99',
        ])->assertRedirect(route('teachers.show', $teacher->uid));
        $this->assertTrue(Hash::check('GivenByAdmin99', $teacher->user->fresh()->password));

        // Log out admin
        $this->post(route('logout'));

        // 4. Teacher can log in using Mobile Number, Staff UID, Employee No., or Email!
        foreach (['01799887766', $teacher->uid, '10999', $teacher->user->email] as $loginId) {
            $this->post('/login', [
                'email' => $loginId,
                'password' => 'GivenByAdmin99',
            ])->assertRedirect(route('dashboard'));

            // Teacher sees Change My Password on their dashboard
            $this->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Change My Password')
                ->assertSee($teacher->uid);

            $this->post(route('logout'));
        }

        // 5. Teacher logs in and changes their own password from their panel (/account)
        $this->post('/login', [
            'email' => '01799887766',
            'password' => 'GivenByAdmin99',
        ])->assertRedirect(route('dashboard'));

        $this->post(route('account.password'), [
            'current_password' => 'GivenByAdmin99',
            'new_password' => 'MyNewTeacherPw88!',
            'new_password_confirmation' => 'MyNewTeacherPw88!',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->post(route('logout'));

        // Old password no longer works; new password works with mobile number!
        $this->post('/login', [
            'email' => '01799887766',
            'password' => 'GivenByAdmin99',
        ])->assertSessionHasErrors('email');

        $this->post('/login', [
            'email' => '01799887766',
            'password' => 'MyNewTeacherPw88!',
        ])->assertRedirect(route('dashboard'));
    }
}
