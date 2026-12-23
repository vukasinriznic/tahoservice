<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceRequestAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_open_their_own_service_request(): void
    {
        $client = User::factory()->create();
        $request = ServiceRequest::factory()->create(['user_id' => $client->id]);

        $this->actingAs($client)
            ->get(route('service-requests.show', $request))
            ->assertOk();
    }

    public function test_client_cannot_open_another_clients_service_request(): void
    {
        $client = User::factory()->create();
        $other = ServiceRequest::factory()->create();

        $this->actingAs($client)
            ->get(route('service-requests.show', $other))
            ->assertForbidden();
    }

    public function test_technician_and_administrator_can_open_any_service_request(): void
    {
        $request = ServiceRequest::factory()->create();

        $this->actingAs(User::factory()->serviser()->create())
            ->get(route('service-requests.show', $request))
            ->assertOk();

        $this->actingAs(User::factory()->administrator()->create())
            ->get(route('service-requests.show', $request))
            ->assertOk();
    }

    public function test_client_only_sees_their_own_requests_in_the_list(): void
    {
        $client = User::factory()->create();
        $mine = ServiceRequest::factory()->create(['user_id' => $client->id, 'description' => 'MOJ-ZAHTEV-MARKER']);
        ServiceRequest::factory()->create(['description' => 'TUDJ-ZAHTEV-MARKER']);

        $response = $this->actingAs($client)->get(route('service-requests.index'));

        $response->assertOk();
        $this->assertTrue($response->viewData('serviceRequests')->contains('id', $mine->id));
        $this->assertCount(1, $response->viewData('serviceRequests'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $request = ServiceRequest::factory()->create();

        $this->get(route('service-requests.show', $request))->assertRedirect('/login');
    }
}
