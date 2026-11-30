<?php

namespace Tests\Feature;

use App\Models\Tree;
use App\Models\TreeType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TreeApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_only_the_users_own_trees(): void
    {
        $user = User::factory()->create();
        Tree::factory()->count(2)->for($user)->create();
        Tree::factory()->create(); // de otra persona

        $this->actingAs($user)->getJson('/api/trees')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['id', 'level', 'health', 'status', 'tree_type']]]);
    }

    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/trees')->assertUnauthorized();
    }

    public function test_show_returns_an_own_tree(): void
    {
        $user = User::factory()->create();
        $tree = Tree::factory()->for($user)->create();

        $this->actingAs($user)->getJson("/api/trees/{$tree->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $tree->id)
            ->assertJsonMissingPath('data.nickname');
    }

    public function test_show_rejects_another_users_tree(): void
    {
        $user = User::factory()->create();
        $tree = Tree::factory()->create();

        $this->actingAs($user)->getJson("/api/trees/{$tree->id}")->assertForbidden();
    }

    public function test_show_returns_404_for_a_missing_tree(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/trees/9999')->assertNotFound();
    }

    public function test_store_plants_a_tree_with_server_defaults(): void
    {
        $user = User::factory()->create(['green_coins' => 100]);
        $type = TreeType::factory()->create(['cost' => 0]);

        $this->actingAs($user)->postJson('/api/trees', ['tree_type_id' => $type->id])
            ->assertCreated()
            ->assertJsonPath('data.level', 0)
            ->assertJsonPath('data.health', 100)
            ->assertJsonPath('data.status', 'ACTIVE');

        $this->assertDatabaseHas('trees', ['user_id' => $user->id, 'tree_type_id' => $type->id]);
    }

    public function test_store_ignores_internal_fields_sent_by_the_client(): void
    {
        $user = User::factory()->create();
        $type = TreeType::factory()->create(['cost' => 0]);

        $this->actingAs($user)->postJson('/api/trees', [
            'tree_type_id' => $type->id,
            'level' => 10,
            'health' => 1,
            'status' => 'DEAD',
            'user_id' => 999,
        ])
            ->assertCreated()
            ->assertJsonPath('data.level', 0)
            ->assertJsonPath('data.health', 100)
            ->assertJsonPath('data.status', 'ACTIVE');

        $this->assertDatabaseHas('trees', ['user_id' => $user->id]);
    }

    public function test_store_charges_the_seed_cost(): void
    {
        $user = User::factory()->create(['green_coins' => 100]);
        $type = TreeType::factory()->create(['cost' => 15]);

        $this->actingAs($user)->postJson('/api/trees', ['tree_type_id' => $type->id])->assertCreated();

        $this->assertSame(85, $user->fresh()->green_coins);
    }

    public function test_store_rejects_when_funds_are_insufficient(): void
    {
        $user = User::factory()->create(['green_coins' => 10]);
        $type = TreeType::factory()->create(['cost' => 15]);

        $this->actingAs($user)->postJson('/api/trees', ['tree_type_id' => $type->id])
            ->assertConflict()
            ->assertJsonPath('code', 'INSUFFICIENT_FUNDS');

        $this->assertDatabaseCount('trees', 0);
        $this->assertSame(10, $user->fresh()->green_coins);
    }

    public function test_store_validates_the_tree_type(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/trees', [])
            ->assertUnprocessable()->assertJsonValidationErrors('tree_type_id');

        $this->actingAs($user)->postJson('/api/trees', ['tree_type_id' => 9999])
            ->assertUnprocessable()->assertJsonValidationErrors('tree_type_id');
    }

    public function test_store_requires_authentication(): void
    {
        $this->postJson('/api/trees', ['tree_type_id' => 1])->assertUnauthorized();
    }
}