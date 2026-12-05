<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_update_name_email_phone_and_password(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@school.test',
            'phone' => '01700000000',
            'password' => 'OldPass123!',
            'is_active' => true,
        ]);

        $this->actingAs($user)->get(route('account.edit'))
            ->assertOk()
            ->assertSee('My Account');

        $this->actingAs($user)->post(route('account.profile'), [
            'name' => 'New Admin Name',
            'email' => 'newadmin@school.test',
            'phone' => '01812345678',
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame('New Admin Name', $user->name);
        $this->assertSame('newadmin@school.test', $user->email);
        $this->assertSame('01812345678', $user->phone);

        // Wrong current password rejected
        $this->actingAs($user)->post(route('account.password'), [
            'current_password' => 'WrongPass!',
            'new_password' => 'NewPass123!',
            'new_password_confirmation' => 'NewPass123!',
        ])->assertSessionHasErrors('current_password');

        // Correct current password updates password
        $this->actingAs($user)->post(route('account.password'), [
            'current_password' => 'OldPass123!',
            'new_password' => 'NewPass123!',
            'new_password_confirmation' => 'NewPass123!',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue(Hash::check('NewPass123!', $user->fresh()->password));
    }
}
