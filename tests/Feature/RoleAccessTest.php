<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Which role may open which page. 'sr' marks routes that take a service request.
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        $all = ['klijent', 'serviser', 'administrator'];

        return [
            'client dashboard' => ['dashboard.klijent', false, ['klijent']],
            'technician dashboard' => ['dashboard.serviser', false, ['serviser']],
            'admin dashboard' => ['dashboard.admin', false, ['administrator']],
            'book a service' => ['service-requests.create', false, ['klijent']],
            'diagnostics list' => ['diagnostics.index', false, ['serviser']],
            'diagnostic form' => ['diagnostics.create', true, ['serviser']],
            'repairs list' => ['repairs.index', false, ['serviser']],
            'repair form' => ['repairs.create', true, ['serviser']],
            'new part form' => ['parts.create', false, ['administrator']],
            'users list' => ['users.index', false, ['administrator']],
            'new user form' => ['users.create', false, ['administrator']],
            'reports' => ['reports.index', false, ['administrator']],
            'service requests list' => ['service-requests.index', false, $all],
            'parts list' => ['parts.index', false, $all],
            'profile' => ['profile.show', false, $all],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_role_gets_the_expected_response(string $route, bool $needsRequest, array $allowedRoles): void
    {
        $parameters = $needsRequest ? [ServiceRequest::factory()->status('zavrsena_dijagnostika')->create()] : [];
        $url = route($route, $parameters);

        $this->get($url)->assertRedirect('/login');

        foreach (['klijent', 'serviser', 'administrator'] as $role) {
            $response = $this->actingAs(User::factory()->create(['role' => $role]))->get($url);

            in_array($role, $allowedRoles, true)
                ? $response->assertOk()
                : $response->assertForbidden();
        }
    }

    public function test_technician_cannot_use_admin_actions(): void
    {
        $technician = User::factory()->serviser()->create();
        $part = \App\Models\Part::factory()->create();
        $victim = User::factory()->create();

        $this->actingAs($technician);

        $this->post(route('parts.store'), ['name' => 'x', 'code' => 'X-1', 'quantity' => 1])->assertForbidden();
        $this->put(route('parts.update', $part), ['name' => 'x', 'code' => 'X-2', 'quantity' => 1])->assertForbidden();
        $this->delete(route('parts.destroy', $part))->assertForbidden();
        $this->delete(route('users.destroy', $victim))->assertForbidden();
        $this->put(route('users.update', $victim), [
            'name' => 'a', 'surname' => 'b', 'email' => 'c@example.com', 'role' => 'administrator',
        ])->assertForbidden();

        $this->assertNotNull($part->fresh());
        $this->assertNotNull($victim->fresh());
        $this->assertSame('klijent', $victim->fresh()->role);
    }

    public function test_client_cannot_use_technician_actions(): void
    {
        $client = User::factory()->create();
        $request = ServiceRequest::factory()->create(['user_id' => $client->id]);

        $this->actingAs($client)
            ->post(route('diagnostics.store'), [
                'service_request_id' => $request->id,
                'problem_description' => 'x',
                'diagnostic_results' => 'y',
            ])
            ->assertForbidden();

        $this->assertSame('zakazano', $request->fresh()->status);
        $this->assertDatabaseCount('diagnostics', 0);
    }
}
