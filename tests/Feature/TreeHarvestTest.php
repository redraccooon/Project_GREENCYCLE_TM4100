<?php

namespace Tests\Feature;

use App\Enums\TreeStatus;
use App\Models\Tree;
use App\Models\TreeType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TreeHarvestTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_harvest_a_mature_tree_and_receives_the_reward(): void
    {
        $user = User::factory()->create(['green_coins' => 50]);
        $type = TreeType::factory()->create(['harvest_reward' => 10]);
        $tree = Tree::factory()->mature()->for($user)->for($type)->create();

        $this->actingAs($user)->postJson("/api/trees/{$tree->id}/harvest")
            ->assertOk()
            ->assertJsonPath('reward', 10)
            ->assertJsonPath('green_coins', 60)
            ->assertJsonPath('tree.status', 'HARVESTED');

        $tree->refresh();
        $this->assertSame(TreeStatus::Harvested, $tree->status);
        $this->assertNotNull($tree->harvested_at);
        $this->assertSame(60, $user->fresh()->green_coins);
    }

    public function test_harvesting_twice_does_not_pay_twice(): void
    {
        $user = User::factory()->create(['green_coins' => 50]);
        $tree = Tree::factory()->mature()->for($user)->create();

        $this->actingAs($user)->postJson("/api/trees/{$tree->id}/harvest")->assertOk();
        $this->actingAs($user)->postJson("/api/trees/{$tree->id}/harvest")
            ->assertConflict()
            ->assertJsonPath('code', 'TREE_NOT_HARVESTABLE');

        $this->assertSame(60, $user->fresh()->green_coins);
    }

    public function test_an_active_tree_cannot_be_harvested(): void
    {
        $user = User::factory()->create(['green_coins' => 50]);
        $tree = Tree::factory()->for($user)->create();

        $this->actingAs($user)->postJson("/api/trees/{$tree->id}/harvest")
            ->assertConflict()
            ->assertJsonPath('status', 'ACTIVE');

        $this->assertSame(50, $user->fresh()->green_coins);
    }

    public function test_a_user_cannot_harvest_another_users_tree(): void
    {
        $user = User::factory()->create();
        $tree = Tree::factory()->mature()->create();

        $this->actingAs($user)->postJson("/api/trees/{$tree->id}/harvest")->assertForbidden();
    }

    public function test_a_guest_cannot_harvest(): void
    {
        $tree = Tree::factory()->mature()->create();

        $this->postJson("/api/trees/{$tree->id}/harvest")->assertUnauthorized();
    }
}