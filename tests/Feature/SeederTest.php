<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_one_demo_account_per_role_and_a_second_technician(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame('klijent', User::where('email', 'klijent@tahoservis.com')->value('role'));
        $this->assertSame('serviser', User::where('email', 'serviser@tahoservis.com')->value('role'));
        $this->assertSame('administrator', User::where('email', 'admin@tahoservis.com')->value('role'));

        $second = User::where('email', 'serviser2@tahoservis.com')->first();
        $this->assertNotNull($second);
        $this->assertSame('serviser', $second->role);
        $this->assertSame('Petar', $second->name);
        $this->assertSame('Petrović', $second->surname);
    }

    public function test_seeder_contains_no_personal_accounts(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::where('email', 'not like', '%@tahoservis.com')->count());
    }
}
