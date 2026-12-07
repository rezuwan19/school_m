<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AcademicYearCreationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['management.settings', 'results.marks'] as $perm) {
            Permission::findOrCreate($perm);
        }
        $role = Role::findOrCreate('super_admin');
        $role->syncPermissions(Permission::all());

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('super_admin');
    }

    public function test_results_page_shows_shortcut_when_no_academic_year_and_settings_creates_it(): void
    {
        // When no academic year exists, Exam & Results shows a direct shortcut to Settings#academic-years
        $this->actingAs($this->admin)->get(route('results.index'))
            ->assertOk()
            ->assertSee('Create an academic year first')
            ->assertSee('+ Create Academic Year');

        // Create 2026 in Settings
        $this->actingAs($this->admin)->post(route('settings.years.store'), [
            'name' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'is_current' => '1',
        ])->assertRedirect();

        $y26 = AcademicYear::where('name', '2026')->firstOrFail();
        $this->assertTrue((bool) $y26->is_current);

        // Now Exam & Results shows the exam creation form
        $this->actingAs($this->admin)->get(route('results.index'))
            ->assertOk()
            ->assertSee('Create exam');

        // Create 2027 and switch back to 2026
        $this->actingAs($this->admin)->post(route('settings.years.store'), [
            'name' => '2027',
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-12-31',
            'is_current' => '1',
        ])->assertRedirect();

        $this->assertTrue((bool) AcademicYear::where('name', '2027')->value('is_current'));
        $this->assertFalse((bool) $y26->fresh()->is_current);

        $this->actingAs($this->admin)->post(route('settings.years.current', $y26->id))->assertRedirect();
        $this->assertTrue((bool) $y26->fresh()->is_current);
    }
}
