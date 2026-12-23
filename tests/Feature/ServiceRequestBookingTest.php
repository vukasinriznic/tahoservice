<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceRequestBookingTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'tachograph_type' => 'digitalni',
            'description' => 'Ne belezi brzinu.',
            'desired_date' => now()->addDays(2)->toDateString(),
            'phone' => '+381 60 111 2233',
        ], $overrides);
    }

    public function test_client_can_book_with_one_of_their_own_vehicles(): void
    {
        $client = User::factory()->create();
        $vehicle = Vehicle::factory()->create(['user_id' => $client->id]);

        $this->actingAs($client)
            ->post(route('service-requests.store'), $this->payload(['vehicle_id' => $vehicle->id]))
            ->assertRedirect(route('service-requests.index'));

        $this->assertDatabaseHas('service_requests', [
            'user_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'zakazano',
        ]);
    }

    public function test_client_cannot_book_with_another_clients_vehicle(): void
    {
        $client = User::factory()->create();
        $foreignVehicle = Vehicle::factory()->create();

        $this->actingAs($client)
            ->post(route('service-requests.store'), $this->payload(['vehicle_id' => $foreignVehicle->id]))
            ->assertSessionHasErrors('vehicle_id');

        $this->assertSame(0, ServiceRequest::count());
    }

    public function test_booking_with_a_nonexistent_vehicle_is_rejected(): void
    {
        $client = User::factory()->create();

        $this->actingAs($client)
            ->post(route('service-requests.store'), $this->payload(['vehicle_id' => 9999]))
            ->assertSessionHasErrors('vehicle_id');

        $this->assertSame(0, ServiceRequest::count());
    }

    public function test_client_can_book_with_a_new_vehicle(): void
    {
        $client = User::factory()->create();

        $this->actingAs($client)
            ->post(route('service-requests.store'), $this->payload([
                'registration' => 'BG-555-ZZ',
                'brand' => 'Iveco',
                'model' => 'Daily',
            ]))
            ->assertRedirect(route('service-requests.index'));

        $vehicle = Vehicle::where('registration', 'BG-555-ZZ')->firstOrFail();
        $this->assertSame($client->id, $vehicle->user_id);
        $this->assertDatabaseHas('service_requests', ['user_id' => $client->id, 'vehicle_id' => $vehicle->id]);
    }

    public function test_only_clients_can_book(): void
    {
        $vehicle = Vehicle::factory()->create();

        foreach ([User::factory()->serviser()->create(), User::factory()->administrator()->create()] as $user) {
            $this->actingAs($user)
                ->post(route('service-requests.store'), $this->payload(['vehicle_id' => $vehicle->id]))
                ->assertForbidden();
        }

        $this->assertSame(0, ServiceRequest::count());
    }
}
