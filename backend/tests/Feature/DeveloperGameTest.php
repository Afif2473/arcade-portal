<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class DeveloperGameTest extends TestCase
{
    use RefreshDatabase;

    public function test_developer_can_create_a_game(): void
    {
        $dev = User::factory()->create(['role' => 'developer']);

        $response = $this->actingAs($dev, 'sanctum')->postJson('/api/developer/games', [
            'title' => 'Galactic Invaders',
            'slug' => 'galactic-invaders',
            'short_description' => 'A retro arcade shooter',
            'aspect_ratio' => '16:9',
            'category' => 'action',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('game.slug', 'galactic-invaders')
            ->assertJsonPath('game.status', 'draft');

        $this->assertDatabaseHas('games', [
            'slug' => 'galactic-invaders',
            'developer_id' => $dev->id,
        ]);
    }

    public function test_player_cannot_create_a_game(): void
    {
        $player = User::factory()->create(['role' => 'player']);

        $response = $this->actingAs($player, 'sanctum')->postJson('/api/developer/games', [
            'title' => 'Sneaky Player Game',
            'slug' => 'sneaky-game',
        ]);

        $response->assertStatus(403);
    }

    public function test_slug_must_be_unique(): void
    {
        $dev = User::factory()->create(['role' => 'developer']);
        Game::create([
            'developer_id' => $dev->id,
            'title' => 'Existing Game',
            'slug' => 'existing-game',
            'status' => 'draft',
        ]);

        $response = $this->actingAs($dev, 'sanctum')->postJson('/api/developer/games', [
            'title' => 'Duplicate Slug',
            'slug' => 'existing-game',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_developer_can_register_game_with_category_and_thumbnail(): void
    {
        Storage::fake(config('filesystems.game_assets_disk'));
        $dev = User::factory()->create(['role' => 'developer']);

        $res = $this->actingAs($dev)->postJson('/api/developer/games', [
            'title' => 'Thumb Game',
            'slug' => 'thumb-game',
            'category' => 'puzzle',
            'thumbnail' => UploadedFile::fake()->createWithContent(
                'cover.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=')
            ),
        ]);

        $res->assertCreated()->assertJsonPath('game.category', 'puzzle');
        Storage::disk(config('filesystems.game_assets_disk'))
            ->assertExists($res->json('game.thumbnail_path'));
    }

    public function test_register_rejects_unknown_category(): void
    {
        $dev = User::factory()->create(['role' => 'developer']);
        $this->actingAs($dev)->postJson('/api/developer/games', [
            'title' => 'X', 'slug' => 'x', 'category' => 'nope',
        ])->assertJsonValidationErrors('category');
    }
}
