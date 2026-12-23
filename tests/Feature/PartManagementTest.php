<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->administrator()->create();
    }

    public function test_administrator_can_add_a_part(): void
    {
        $this->actingAs($this->admin())
            ->post(route('parts.store'), [
                'name' => 'Senzor brzine',
                'code' => 'SB-900',
                'supplier' => 'VDO',
                'quantity' => 7,
            ])
            ->assertRedirect(route('parts.index'));

        $this->assertDatabaseHas('parts', ['code' => 'SB-900', 'quantity' => 7]);
    }

    public function test_part_code_must_be_unique_and_quantity_non_negative(): void
    {
        Part::factory()->create(['code' => 'DUP-1']);

        $this->actingAs($this->admin())
            ->post(route('parts.store'), ['name' => 'A', 'code' => 'DUP-1', 'quantity' => -1])
            ->assertSessionHasErrors(['code', 'quantity']);

        $this->assertSame(1, Part::count());
    }

    public function test_administrator_can_update_and_delete_a_part(): void
    {
        $admin = $this->admin();
        $part = Part::factory()->create(['quantity' => 3]);

        $this->actingAs($admin)
            ->put(route('parts.update', $part), [
                'name' => $part->name,
                'code' => $part->code,
                'quantity' => 12,
            ])
            ->assertRedirect(route('parts.index'));
        $this->assertSame(12, $part->fresh()->quantity);

        $this->actingAs($admin)->delete(route('parts.destroy', $part))->assertRedirect(route('parts.index'));
        $this->assertNull($part->fresh());
    }

    public function test_search_filters_the_parts_list_by_name_or_code(): void
    {
        $match = Part::factory()->create(['name' => 'Senzor brzine', 'code' => 'AA-1']);
        Part::factory()->create(['name' => 'Baterija', 'code' => 'BB-2']);

        $response = $this->actingAs(User::factory()->serviser()->create())
            ->get(route('parts.index', ['search' => 'Senzor']));

        $response->assertOk();
        $this->assertSame([$match->id], $response->viewData('parts')->pluck('id')->all());
    }
}
