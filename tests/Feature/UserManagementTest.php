<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->administrator()->create();
    }

    public function test_administrator_can_create_a_user_with_a_role(): void
    {
        $this->actingAs($this->admin())
            ->post(route('users.store'), [
                'name' => 'Marko',
                'surname' => 'Nikolic',
                'email' => 'marko@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'serviser',
            ])
            ->assertRedirect(route('users.index'));

        $user = User::where('email', 'marko@example.com')->firstOrFail();
        $this->assertSame('serviser', $user->role);
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_user_validation_rejects_bad_role_and_duplicate_email(): void
    {
        $existing = User::factory()->create();

        $this->actingAs($this->admin())
            ->post(route('users.store'), [
                'name' => 'A', 'surname' => 'B',
                'email' => $existing->email,
                'password' => 'password123', 'password_confirmation' => 'password123',
                'role' => 'superadmin',
            ])
            ->assertSessionHasErrors(['email', 'role']);
    }

    public function test_administrator_can_change_a_role_and_delete_a_user(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->put(route('users.update', $user), [
                'name' => $user->name, 'surname' => $user->surname,
                'email' => $user->email, 'role' => 'serviser',
            ])
            ->assertRedirect(route('users.index'));
        $this->assertSame('serviser', $user->fresh()->role);

        $this->actingAs($admin)->delete(route('users.destroy', $user))->assertRedirect(route('users.index'));
        $this->assertNull($user->fresh());
    }

    public function test_search_matches_name_surname_or_email(): void
    {
        $match = User::factory()->create(['surname' => 'Zzyzx']);
        User::factory()->create(['surname' => 'Other', 'name' => 'Other', 'email' => 'other@example.org']);

        $response = $this->actingAs($this->admin())->get(route('users.index', ['search' => 'Zzyzx']));

        $response->assertOk();
        $this->assertSame([$match->id], $response->viewData('users')->pluck('id')->all());
    }
}
