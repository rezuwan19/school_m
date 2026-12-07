<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\PermissionsSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffRolesAndSpecialistTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private User $principal;
    private AcademicYear $year;
    private Section $sec6A;
    private Section $sec7A;
    private Section $sec8A;
    private Subject $math;
    private Subject $english;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([RolesSeeder::class, PermissionsSeeder::class, CoreAccessSeeder::class] as $seeder) {
            $this->seed($seeder);
        }

        $this->superAdmin = User::create(['name' => 'Super Admin', 'email' => 'sa@school.test', 'password' => 'secret123', 'is_active' => true]);
        $this->superAdmin->assignRole('super_admin');

        $this->principal = User::create(['name' => 'Principal Main', 'email' => 'principal@school.test', 'password' => 'secret123', 'is_active' => true]);
        $this->principal->assignRole('principal');

        $this->year = AcademicYear::create([
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);

        $c6 = SchoolClass::create(['name' => 'Class 6', 'numeric_level' => 6]);
        $c7 = SchoolClass::create(['name' => 'Class 7', 'numeric_level' => 7]);
        $c8 = SchoolClass::create(['name' => 'Class 8', 'numeric_level' => 8]);

        $this->sec6A = Section::create(['school_class_id' => $c6->id, 'name' => 'A']);
        $this->sec7A = Section::create(['school_class_id' => $c7->id, 'name' => 'A']);
        $this->sec8A = Section::create(['school_class_id' => $c8->id, 'name' => 'A']);

        $this->math = Subject::create(['name' => 'Mathematics', 'code' => '109']);
        $this->english = Subject::create(['name' => 'English', 'code' => '107']);
    }

    public function test_custom_staff_roles_peon_and_separate_principal_excluded_from_staff_list(): void
    {
        // 1. Super Admin creates a separate Principal account in Access Control
        $this->actingAs($this->superAdmin)->post(route('access.principals.store'), [
            'name' => 'Second Principal',
            'email' => 'principal2@school.test',
            'password' => 'Secret123!',
        ])->assertRedirect();

        $pr2 = User::where('email', 'principal2@school.test')->firstOrFail();
        $this->assertTrue($pr2->hasRole('principal'));

        // Even if someone erroneously attached a Teacher row to a Principal, Staff index excludes Principal!
        Teacher::create(['user_id' => $pr2->id, 'employee_no' => 'PR-002', 'status' => 'active']);

        // 2. Principal creates a new custom Staff Role ("Office Assistant") right from Staff
        $this->actingAs($this->principal)->post(route('teachers.roles.store'), [
            'display_label' => 'Office Assistant',
            'subtitle' => 'Front office support',
        ])->assertRedirect();

        // 3. Create Peon & Office Assistant & Headmaster inside Staff
        $this->actingAs($this->principal)->post(route('teachers.store'), [
            'name' => 'Rahim Mia',
            'email' => 'rahim.peon@school.test',
            'password' => 'Secret123!',
            'employee_no' => 'STF-101',
            'role' => 'peon',
        ])->assertRedirect();

        $this->actingAs($this->principal)->post(route('teachers.store'), [
            'name' => 'Karim Clerk',
            'email' => 'karim.oa@school.test',
            'password' => 'Secret123!',
            'employee_no' => 'STF-102',
            'role' => 'office_assistant',
        ])->assertRedirect();

        $this->actingAs($this->principal)->post(route('teachers.store'), [
            'name' => 'Headmaster Sir',
            'email' => 'hm@school.test',
            'password' => 'Secret123!',
            'employee_no' => 'HM-001',
            'role' => 'head_teacher',
        ])->assertRedirect();

        // 4. Staff list shows Headmaster, Peon, Office Assistant, and NEVER shows Second Principal
        $staffPage = $this->actingAs($this->principal)->get(route('teachers.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Headmaster Sir', $staffPage);
        $this->assertStringContainsString('Rahim Mia', $staffPage);
        $this->assertStringContainsString('Peon / Office Support', $staffPage);
        $this->assertStringContainsString('Karim Clerk', $staffPage);
        $this->assertStringContainsString('Office Assistant', $staffPage);
        $this->assertStringNotContainsString('Second Principal', $staffPage);

        // Filter by General Staff shows Peon & Office Assistant, excludes Headmaster
        $genPage = $this->actingAs($this->principal)->get(route('teachers.index', ['group' => 'general_staff']))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Rahim Mia', $genPage);
        $this->assertStringContainsString('Karim Clerk', $genPage);
        $this->assertStringNotContainsString('Headmaster Sir', $genPage);
    }

    public function test_assistant_teacher_specialist_subject_class_teacher_and_mixed_class_subjects(): void
    {
        // Create Assistant Teacher who is a Mathematics Specialist and Class Teacher of Class 6 - A
        $this->actingAs($this->principal)->post(route('teachers.store'), [
            'name' => 'Anwar Sir',
            'email' => 'anwar@school.test',
            'password' => 'Secret123!',
            'employee_no' => 'AT-201',
            'role' => 'teacher',
            'primary_subject_id' => $this->math->id,
            'specialist_note' => 'Math Specialist',
            'class_teacher_section_id' => $this->sec6A->id,
        ])->assertRedirect();

        $t = Teacher::where('employee_no', 'AT-201')->firstOrFail();
        $this->assertTrue($t->user->hasRole('teacher'));
        $this->assertSame($this->math->id, (int) $t->primary_subject_id);
        $this->assertSame($t->id, (int) $this->sec6A->fresh()->class_teacher_id);

        // Assign Math to most classes (6-A, 7-A) and English to Class 8-A
        $this->actingAs($this->principal)->post(route('teachers.assign', $t->uid), [
            'groups' => [
                0 => [
                    'section_ids' => [$this->sec6A->id, $this->sec7A->id],
                    'subject_ids' => [$this->math->id],
                ],
                1 => [
                    'section_ids' => [$this->sec8A->id],
                    'subject_ids' => [$this->english->id],
                ],
            ],
        ])->assertRedirect();

        $profileHtml = $this->actingAs($this->principal)->get(route('teachers.show', $t->uid))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Assistant Teacher', $profileHtml);
        $this->assertStringContainsString('Specialist: Mathematics (Math Specialist)', $profileHtml);
        $this->assertStringContainsString('Class Teacher: Class 6 - A', $profileHtml);
        $this->assertStringContainsString('Class 7 - A', $profileHtml);
        $this->assertStringContainsString('Class 8 - A', $profileHtml);
        $this->assertStringContainsString('English', $profileHtml);
    }

    public function test_super_admin_can_create_another_super_admin_and_toggle_leadership_accounts(): void
    {
        $this->actingAs($this->superAdmin)->post(route('access.super_admins.store'), [
            'name' => 'Co Super Admin',
            'email' => 'sa2@school.test',
            'password' => 'Secret123!',
        ])->assertRedirect();

        $sa2 = User::where('email', 'sa2@school.test')->firstOrFail();
        $this->assertTrue($sa2->hasRole('super_admin'));
        $this->assertTrue((bool) $sa2->is_active);

        $this->actingAs($this->superAdmin)->post(route('access.users.toggle', $sa2->id))->assertRedirect();
        $this->assertFalse((bool) $sa2->fresh()->is_active);
    }
}
