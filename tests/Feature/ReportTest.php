<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Models\Repair;
use App\Models\RepairPart;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private function reportFor(string $from = '2026-01-01', string $to = '2026-01-31')
    {
        return $this->actingAs(User::factory()->administrator()->create())
            ->get(route('reports.index', ['date_from' => $from, 'date_to' => $to]));
    }

    public function test_average_processing_time_is_calculated_in_whole_days(): void
    {
        ServiceRequest::factory()->status('zavrseno')->create([
            'created_at' => '2026-01-10 08:00:00',
            'updated_at' => '2026-01-14 17:00:00',
        ]);
        ServiceRequest::factory()->status('zavrseno')->create([
            'created_at' => '2026-01-12 09:00:00',
            'updated_at' => '2026-01-14 10:00:00',
        ]);
        // Not completed, so it must not influence the average.
        ServiceRequest::factory()->status('zakazano')->create([
            'created_at' => '2026-01-02 09:00:00',
            'updated_at' => '2026-01-30 10:00:00',
        ]);

        $response = $this->reportFor();

        $response->assertOk();
        $this->assertSame(3.0, (float) $response->viewData('avgDays'));
        $this->assertSame(3, $response->viewData('totalServices'));
        $this->assertSame(2, $response->viewData('completedRepairs'));
    }

    public function test_average_is_zero_when_nothing_is_completed(): void
    {
        $response = $this->reportFor();

        $response->assertOk();
        $this->assertSame(0.0, (float) $response->viewData('avgDays'));
    }

    public function test_active_technicians_are_counted_by_assigned_requests(): void
    {
        $assigned = User::factory()->serviser()->create();
        User::factory()->serviser()->create(); // never assigned to anything
        $client = User::factory()->create();

        ServiceRequest::factory()->create([
            'user_id' => $client->id,
            'serviser_id' => $assigned->id,
            'created_at' => '2026-01-10 08:00:00',
        ]);

        $response = $this->reportFor();

        $this->assertSame(1, $response->viewData('activeServisers'));
    }

    public function test_technician_who_only_created_requests_is_not_counted(): void
    {
        // A technician that happens to own a request as a client (user_id) was
        // counted by the old relation; assignment is what matters.
        $technician = User::factory()->serviser()->create();
        ServiceRequest::factory()->create(['user_id' => $technician->id]);

        $response = $this->reportFor();

        $this->assertSame(0, $response->viewData('activeServisers'));
    }

    public function test_most_used_parts_are_listed(): void
    {
        $part = Part::factory()->create();
        $repair = Repair::factory()->create();
        RepairPart::factory()->create(['repair_id' => $repair->id, 'part_id' => $part->id, 'quantity_used' => 3]);

        $response = $this->reportFor();

        $top = $response->viewData('topParts')->first();
        $this->assertSame($part->id, $top->id);
        $this->assertEquals(3, $top->total_used);
    }

    public function test_only_administrators_can_open_reports(): void
    {
        $this->actingAs(User::factory()->serviser()->create())
            ->get(route('reports.index'))->assertForbidden();
        $this->actingAs(User::factory()->create())
            ->get(route('reports.index'))->assertForbidden();
    }
}
