<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class DatabaseFixturesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_child_category_uses_its_parents_department(): void
    {
        $parent = Category::factory()->create();
        $child = Category::factory()->childOf($parent)->create()->refresh();

        $this->assertTrue($child->parent->is($parent));
        $this->assertEquals($parent->department_id, $child->department_id);
    }

    public function test_default_seeder_does_not_create_accounts(): void
    {
        $before = User::count();
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($before, User::count());
    }
}
