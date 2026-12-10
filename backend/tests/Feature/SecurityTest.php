<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function makeGame(User $dev, array $attrs = []): Game
    {
        return Game::create(array_merge([
            'developer_id' => $dev->id,
            'title' => 'Game',
            'slug' => 'my-game',
            'category' => 'action',
            'status' => 'published',
        ], $attrs));
    }

    private function makeZip(array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return new UploadedFile($path, 'game.zip', 'application/zip', null, true);
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();
        $attempt = fn () => $this->postJson('/api/auth/login', ['login' => $user->email, 'password' => 'wrong']);

        for ($i = 0; $i < 5; $i++) {
            $attempt()->assertStatus(422);
        }
        $attempt()->assertStatus(429);
    }

    public function test_forgot_password_is_rate_limited(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $attempt = fn () => $this->postJson('/api/auth/forgot-password', ['email' => $user->email]);

        for ($i = 0; $i < 3; $i++) {
            $attempt()->assertOk();
        }
        $attempt()->assertStatus(429);
    }

    public function test_access_tokens_expire(): void
    {
        $token = User::factory()->create()->createToken('web-session')->plainTextToken;

        $this->withToken($token)->getJson('/api/user')->assertOk();
        $this->travel(config('sanctum.expiration', 0) + 1)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_password_reset_revokes_existing_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('stolen');

        $this->postJson('/api/auth/reset-password', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'BrandNewPassword123!',
            'password_confirmation' => 'BrandNewPassword123!',
        ])->assertOk();

        $this->assertCount(0, $user->fresh()->tokens);
    }

    public function test_unreleased_games_are_only_visible_to_owner_and_admin(): void
    {
        $dev = User::factory()->create(['role' => 'developer']);
        $this->makeGame($dev, ['slug' => 'hidden', 'status' => 'sandbox']);

        foreach (['/api/games/hidden', '/api/games/hidden/leaderboard'] as $url) {
            $this->app['auth']->forgetGuards();
            $this->getJson($url)->assertNotFound();
            $this->actingAs(User::factory()->create(), 'sanctum')->getJson($url)->assertNotFound();
            $this->actingAs($dev, 'sanctum')->getJson($url)->assertOk();
            $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')->getJson($url)->assertOk();
        }
    }

    public function test_zip_cannot_overwrite_another_game_with_backslash_traversal(): void
    {
        $disk = Storage::fake(config('filesystems.game_assets_disk'));
        $disk->put('games/victim/v1/index.html', 'original');
        $dev = User::factory()->create(['role' => 'developer']);
        $this->makeGame($dev);

        $this->actingAs($dev, 'sanctum')->post('/api/developer/games/my-game/upload', [
            'bundle' => $this->makeZip(['index.html' => 'ok', '..\\..\\victim\\v1\\index.html' => 'pwned']),
        ], ['Accept' => 'application/json']);

        $this->assertSame('original', $disk->get('games/victim/v1/index.html'));
    }

    public function test_reusing_a_freed_slug_cannot_overwrite_the_previous_games_files(): void
    {
        $disk = Storage::fake(config('filesystems.game_assets_disk'));
        $alice = User::factory()->create(['role' => 'developer']);
        $bob = User::factory()->create(['role' => 'developer']);
        $upload = fn (User $u, string $html) => $this->actingAs($u, 'sanctum')
            ->post('/api/developer/games/my-game/upload', ['bundle' => $this->makeZip(['index.html' => $html])], ['Accept' => 'application/json'])
            ->assertCreated();

        $game = $this->makeGame($alice);
        $upload($alice, 'alice');
        $game->update(['slug' => 'renamed']);

        $this->makeGame($bob);
        $upload($bob, 'bob');

        $this->assertSame('alice', $disk->get($game->versions()->first()->s3_prefix.'index.html'));
    }

    public function test_zip_bomb_is_rejected(): void
    {
        Storage::fake(config('filesystems.game_assets_disk'));
        config(['games.max_unpacked_bytes' => 1024]);
        $dev = User::factory()->create(['role' => 'developer']);
        $this->makeGame($dev);

        $this->actingAs($dev, 'sanctum')->post('/api/developer/games/my-game/upload', [
            'bundle' => $this->makeZip(['index.html' => 'ok', 'big.txt' => str_repeat('0', 5000)]),
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('bundle');
    }

    public function test_oversized_save_data_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->makeGame($user);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/games/my-game/saves', ['data' => ['blob' => str_repeat('x', 70 * 1024)]])
            ->assertJsonValidationErrors('data');
    }

    public function test_demo_accounts_cannot_be_seeded_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);

        (new DatabaseSeeder())->run();
    }
}
