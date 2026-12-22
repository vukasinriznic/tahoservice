<?php

namespace Tests\Feature;

use App\Models\Diagnostic;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiagnosticWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_a_diagnostic_assigns_the_technician_and_advances_the_status(): void
    {
        $technician = User::factory()->serviser()->create();
        $request = ServiceRequest::factory()->create();

        $this->actingAs($technician)
            ->post(route('diagnostics.store'), [
                'service_request_id' => $request->id,
                'problem_description' => 'Senzor brzine odstupa.',
                'diagnostic_results' => 'Odstupanje 5%.',
                'recommended_work' => 'Zamena senzora.',
            ])
            ->assertRedirect(route('diagnostics.index'));

        $request->refresh();
        $this->assertSame('zavrsena_dijagnostika', $request->status);
        $this->assertSame($technician->id, $request->serviser_id);
        $this->assertDatabaseHas('diagnostics', [
            'service_request_id' => $request->id,
            'problem_description' => 'Senzor brzine odstupa.',
        ]);
    }

    public function test_required_fields_are_validated(): void
    {
        $technician = User::factory()->serviser()->create();
        $request = ServiceRequest::factory()->create();

        $this->actingAs($technician)
            ->post(route('diagnostics.store'), ['service_request_id' => $request->id])
            ->assertSessionHasErrors(['problem_description', 'diagnostic_results']);

        $this->actingAs($technician)
            ->post(route('diagnostics.store'), [
                'service_request_id' => 9999,
                'problem_description' => 'x',
                'diagnostic_results' => 'y',
            ])
            ->assertSessionHasErrors('service_request_id');

        $this->assertSame(0, Diagnostic::count());
        $this->assertSame('zakazano', $request->fresh()->status);
    }

    public function test_diagnostics_list_only_shows_requests_waiting_for_repair(): void
    {
        $technician = User::factory()->serviser()->create();
        $waiting = Diagnostic::factory()->create([
            'service_request_id' => ServiceRequest::factory()->status('zavrsena_dijagnostika')->create()->id,
        ]);
        $done = Diagnostic::factory()->create([
            'service_request_id' => ServiceRequest::factory()->status('zavrseno')->create()->id,
        ]);

        $response = $this->actingAs($technician)->get(route('diagnostics.index'));

        $response->assertOk();
        $ids = $response->viewData('diagnostics')->pluck('id');
        $this->assertTrue($ids->contains($waiting->id));
        $this->assertFalse($ids->contains($done->id));
    }
}
