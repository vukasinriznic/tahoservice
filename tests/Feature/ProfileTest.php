<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed_for_every_role(): void
    {
        foreach ([User::factory()->create(), User::factory()->serviser()->create(), User::factory()->administrator()->create()] as $user) {
            $this->actingAs($user)->get(route('profile.show'))->assertOk();
        }
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Novo',
                'surname' => 'Prezime',
                'email' => 'novi@example.com',
                'phone' => '+381 60 000 0000',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.show'));

        $user->refresh();
        $this->assertSame('Novo', $user->name);
        $this->assertSame('Prezime', $user->surname);
        $this->assertSame('novi@example.com', $user->email);
    }

    public function test_profile_update_cannot_change_the_role(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'surname' => $user->surname,
            'email' => $user->email,
            'role' => 'administrator',
        ]);

        $this->assertSame('klijent', $user->fresh()->role);
    }

    public function test_email_must_be_unique_but_may_stay_unchanged(): void
    {
        $other = User::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('profile.update'), ['name' => 'A', 'surname' => 'B', 'email' => $other->email])
            ->assertSessionHasErrors('email');

        $this->actingAs($user)
            ->put(route('profile.update'), ['name' => 'A', 'surname' => 'B', 'email' => $user->email])
            ->assertSessionHasNoErrors();
    }

    public function test_password_can_be_changed_with_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.show'));

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_guests_cannot_reach_the_profile(): void
    {
        $this->get(route('profile.show'))->assertRedirect('/login');
        $this->put(route('profile.update'), [])->assertRedirect('/login');
    }
}
