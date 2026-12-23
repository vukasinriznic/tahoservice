<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_services_count_every_open_status_of_the_client_only(): void
    {
        $client = User::factory()->create();

        foreach (['zakazano', 'zavrsena_dijagnostika', 'u_popravci'] as $status) {
            ServiceRequest::factory()->status($status)->create(['user_id' => $client->id]);
        }
        ServiceRequest::factory()->status('zavrseno')->create(['user_id' => $client->id]);
        ServiceRequest::factory()->status('zakazano')->create(); // someone else's

        $response = $this->actingAs($client)->get(route('dashboard.klijent'))->assertOk();

        $this->assertSame(3, $response->viewData('activeServices'));
        $this->assertSame(1, $response->viewData('totalServices'));
    }
}
