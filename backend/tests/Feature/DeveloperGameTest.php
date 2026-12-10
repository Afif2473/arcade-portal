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

    private function makeGame(User $dev, array $attrs = []): Game
    {
        return Game::create(array_merge([
            'developer_id' => $dev->id,
            'title' => 'Original',
            'slug' => 'original',
            'category' => 'action',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ], $attrs));
    }

    private function fakePng(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cover.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='
        ));
    }

    public function test_owner_can_edit_all_metadata(): void
    {
        $dev = User::factory()->create(['role' => 'developer']);
        $this->makeGame($dev);

        $this->actingAs($dev, 'sanctum')->patchJson('/api/developer/games/original', [
            'title' => 'Renamed',
            'slug' => 'renamed',
            'short_description' => 'New tagline',
            'aspect_ratio' => '4:3',
            'category' => 'puzzle',
        ])->assertOk()
        ->assertJsonPath('game.slug', 'renamed')
        ->assertJsonPath('game.category', 'puzzle')
        ->assertJsonPath('game.aspect_ratio', '4:3');
    }

    public function test_replacing_thumbnail_deletes_the_old_file(): void
    {
        $disk = Storage::fake(config('filesystems.game_assets_disk'));
        $dev = User::factory()->create(['role' => 'developer']);
        $disk->put('games/original/thumbnail/old.png', 'x');
        $this->makeGame($dev, ['thumbnail_path' => 'games/original/thumbnail/old.png']);

        // Same request shape as the frontend: multipart POST with _method=PATCH
        $res = $this->actingAs($dev, 'sanctum')->post('/api/developer/games/original', [
            '_method' => 'PATCH',
            'thumbnail' => $this->fakePng(),
        ], ['Accept' => 'application/json']);

        $res->assertOk();
        $disk->assertMissing('games/original/thumbnail/old.png');
        $disk->assertExists($res->json('game.thumbnail_path'));
    }

    public function test_edit_rejects_slug_taken_by_another_game(): void
    {
        $dev = User::factory()->create(['role' => 'developer']);
        $this->makeGame($dev);
        $this->makeGame($dev, ['slug' => 'taken', 'title' => 'Other']);

        $this->actingAs($dev, 'sanctum')
            ->patchJson('/api/developer/games/original', ['slug' => 'taken'])
            ->assertJsonValidationErrors('slug');

        // Re-sending its own slug is fine
        $this->actingAs($dev, 'sanctum')
            ->patchJson('/api/developer/games/original', ['slug' => 'original'])
            ->assertOk();
    }

    public function test_other_developer_cannot_edit_game(): void
    {
        $owner = User::factory()->create(['role' => 'developer']);
        $other = User::factory()->create(['role' => 'developer']);
        $this->makeGame($owner);

        $this->actingAs($other, 'sanctum')
            ->patchJson('/api/developer/games/original', ['title' => 'Hijacked'])
            ->assertForbidden();
    }

    public function test_developer_can_register_game_in_motrix_category(): void
    {
        $dev = User::factory()->create(['role' => 'developer']);

        $this->actingAs($dev, 'sanctum')->postJson('/api/developer/games', [
            'title' => 'Motrix Game',
            'slug' => 'motrix-game',
            'category' => 'motrix',
        ])->assertCreated()
        ->assertJsonPath('game.category', 'motrix');
    }
}
