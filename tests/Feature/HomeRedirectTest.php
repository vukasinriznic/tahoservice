<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_logged_in_users_are_redirected_to_their_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('dashboard.klijent'));
        $this->actingAs(User::factory()->serviser()->create())->get('/')->assertRedirect(route('dashboard.serviser'));
        $this->actingAs(User::factory()->administrator()->create())->get('/')->assertRedirect(route('dashboard.admin'));
    }

    public function test_health_endpoint_reports_a_working_database(): void
    {
        $this->get('/health')->assertOk()->assertSee('ok');
    }
}
