<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Models\Repair;
use App\Models\RepairPart;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepairWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function diagnosedRequest(): ServiceRequest
    {
        return ServiceRequest::factory()->status('zavrsena_dijagnostika')->create();
    }

    private function payload(ServiceRequest $request, array $parts = []): array
    {
        return [
            'service_request_id' => $request->id,
            'work_done' => 'Zamenjen senzor, izvrsena kalibracija.',
            'seal_number' => 'PL-2026-00500',
            'parts' => $parts,
        ];
    }

    public function test_saving_a_repair_decrements_stock_and_completes_the_request(): void
    {
        $technician = User::factory()->serviser()->create();
        $request = $this->diagnosedRequest();
        $part = Part::factory()->create(['quantity' => 5]);

        $response = $this->actingAs($technician)->post(route('repairs.store'), $this->payload($request, [
            $part->id => ['selected' => '1', 'quantity' => '2'],
        ]));

        $response->assertRedirect(route('repairs.index'));
        $this->assertSame(3, $part->fresh()->quantity);
        $this->assertSame('zavrseno', $request->fresh()->status);
        $repair = Repair::where('service_request_id', $request->id)->firstOrFail();
        $this->assertDatabaseHas('repair_parts', [
            'repair_id' => $repair->id,
            'part_id' => $part->id,
            'quantity_used' => 2,
        ]);
    }

    public function test_unselected_parts_do_not_change_stock(): void
    {
        $technician = User::factory()->serviser()->create();
        $request = $this->diagnosedRequest();
        $part = Part::factory()->create(['quantity' => 5]);

        $this->actingAs($technician)->post(route('repairs.store'), $this->payload($request, [
            $part->id => ['quantity' => '3'],
        ]))->assertRedirect(route('repairs.index'));

        $this->assertSame(5, $part->fresh()->quantity);
        $this->assertSame(0, RepairPart::count());
    }

    public function test_repair_is_rejected_when_stock_is_insufficient_and_nothing_is_saved(): void
    {
        $technician = User::factory()->serviser()->create();
        $request = $this->diagnosedRequest();
        $enough = Part::factory()->create(['quantity' => 5]);
        $short = Part::factory()->create(['quantity' => 1]);

        $response = $this->actingAs($technician)->post(route('repairs.store'), $this->payload($request, [
            $enough->id => ['selected' => '1', 'quantity' => '2'],
            $short->id => ['selected' => '1', 'quantity' => '4'],
        ]));

        $response->assertSessionHasErrors();
        // The whole operation is rolled back, including the part that had enough stock.
        $this->assertSame(5, $enough->fresh()->quantity);
        $this->assertSame(1, $short->fresh()->quantity);
        $this->assertSame(0, Repair::count());
        $this->assertSame(0, RepairPart::count());
        $this->assertSame('zavrsena_dijagnostika', $request->fresh()->status);
    }

    public function test_stock_can_be_used_down_to_exactly_zero(): void
    {
        $technician = User::factory()->serviser()->create();
        $request = $this->diagnosedRequest();
        $part = Part::factory()->create(['quantity' => 2]);

        $this->actingAs($technician)->post(route('repairs.store'), $this->payload($request, [
            $part->id => ['selected' => '1', 'quantity' => '2'],
        ]))->assertRedirect(route('repairs.index'));

        $this->assertSame(0, $part->fresh()->quantity);
    }

    public function test_quantity_must_be_a_positive_number(): void
    {
        $technician = User::factory()->serviser()->create();
        $request = $this->diagnosedRequest();
        $part = Part::factory()->create(['quantity' => 5]);

        $this->actingAs($technician)->post(route('repairs.store'), $this->payload($request, [
            $part->id => ['selected' => '1', 'quantity' => '-3'],
        ]))->assertSessionHasErrors();

        $this->assertSame(5, $part->fresh()->quantity);
        $this->assertSame(0, Repair::count());
    }

    public function test_repair_requires_a_finished_diagnostic(): void
    {
        $technician = User::factory()->serviser()->create();
        $booked = ServiceRequest::factory()->status('zakazano')->create();

        $this->actingAs($technician)
            ->post(route('repairs.store'), $this->payload($booked))
            ->assertSessionHasErrors('service_request_id');

        $this->assertSame(0, Repair::count());
        $this->assertSame('zakazano', $booked->fresh()->status);
    }

    public function test_a_completed_request_cannot_receive_a_second_repair(): void
    {
        $technician = User::factory()->serviser()->create();
        $request = $this->diagnosedRequest();
        $part = Part::factory()->create(['quantity' => 10]);
        $payload = $this->payload($request, [$part->id => ['selected' => '1', 'quantity' => '1']]);

        $this->actingAs($technician)->post(route('repairs.store'), $payload)
            ->assertRedirect(route('repairs.index'));
        $this->actingAs($technician)->post(route('repairs.store'), $payload)
            ->assertSessionHasErrors('service_request_id');

        $this->assertSame(1, Repair::count());
        $this->assertSame(9, $part->fresh()->quantity);
    }

    public function test_only_technicians_can_save_repairs(): void
    {
        $request = $this->diagnosedRequest();

        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $user) {
            $this->actingAs($user)
                ->post(route('repairs.store'), $this->payload($request))
                ->assertForbidden();
        }

        $this->assertSame(0, Repair::count());
    }
}
