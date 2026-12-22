<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test',
            'surname' => 'User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $overrides);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')->assertStatus(200);
    }

    public function test_new_users_can_register_as_clients(): void
    {
        $response = $this->post('/register', $this->payload());

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard.klijent', absolute: false));
        $this->assertSame('klijent', User::where('email', 'test@example.com')->value('role'));
    }

    public function test_a_role_cannot_be_chosen_during_registration(): void
    {
        $this->post('/register', $this->payload(['role' => 'administrator']));

        $this->assertSame('klijent', User::where('email', 'test@example.com')->value('role'));
    }

    public function test_surname_and_unique_email_are_required(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->post('/register', $this->payload(['surname' => '', 'email' => 'taken@example.com']))
            ->assertSessionHasErrors(['surname', 'email']);

        $this->assertGuest();
    }
}
