<?php

namespace Tests\Feature\Api;

use App\Models\Favorite;
use App\Models\FavoriteShare;
use App\Models\Song;
use App\Models\User;
use App\Models\UserApiToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FavoriteShareTest extends TestCase
{
    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prefix = 'test_fav_share_'.bin2hex(random_bytes(8)).'_';
        config(['database.connections.mongodb.prefix' => $this->prefix]);
        DB::purge('mongodb');
    }

    protected function tearDown(): void
    {
        try {
            $connection = DB::connection('mongodb');
            if ($connection->getTablePrefix() === $this->prefix && preg_match('/^test_fav_share_[a-f0-9]{16}_$/', $this->prefix)) {
                foreach (['favorites', 'favorite_shares', 'songs', 'users', 'user_api_tokens'] as $collection) {
                    $connection->getCollection($collection)->drop();
                }
            }
            DB::purge('mongodb');
        } finally {
            parent::tearDown();
        }
    }

    /** @return array{0: User, 1: array<string, string>} */
    private function account(string $name): array
    {
        $slug = Str::lower($name).Str::lower(Str::random(5));
        $user = User::query()->create(['name' => $name, 'username' => $slug, 'slug' => $slug, 'email' => $slug.'@example.test', 'password' => 'x', 'status' => 'active', 'is_premium' => 0]);
        $plain = Str::random(64);
        UserApiToken::query()->create(['user_id' => (string) $user->getKey(), 'token_hash' => hash('sha256', $plain), 'expires_at' => now()->addDay()]);

        return [$user, ['Authorization' => 'Bearer '.$plain]];
    }

    private function favorite(User $user, string $title, array $extra = []): void
    {
        $song = Song::query()->create($extra + ['title' => $title, 'slug' => Str::slug($title).'-'.Str::lower(Str::random(4)), 'status' => 'published']);
        Favorite::query()->create(['user_id' => (string) $user->getKey(), 'song_id' => (string) $song->getKey()]);
    }

    private function guest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => '']);
    }

    public function test_anyone_holding_the_link_sees_the_owners_public_favorites_and_nothing_private(): void
    {
        [$owner, $headers] = $this->account('Chu So Huu');
        $this->favorite($owner, 'Cong khai');
        $this->favorite($owner, 'Bi chan', ['status' => 'blocked']);
        [$stranger] = $this->account('Nguoi La');
        $this->favorite($stranger, 'Cua nguoi khac');

        $token = $this->postJson('/api/v1/me/favorites/share', [], $headers)->assertOk()->json('data.token');
        $this->assertSame(32, strlen($token));

        $response = $this->guest()->getJson('/api/v1/shared/favorites/'.$token)->assertOk();

        $this->assertSame('Chu So Huu', $response->json('data.owner.name'));
        $this->assertSame(['Cong khai'], array_column($response->json('data.songs'), 'title'));
        $this->assertStringNotContainsString($owner->email, $response->getContent());
        $this->assertStringNotContainsString((string) $owner->getKey(), $response->getContent());
    }

    public function test_the_link_stays_the_same_until_it_is_switched_off_and_then_stops_working(): void
    {
        [$owner, $headers] = $this->account('Owner');
        $this->favorite($owner, 'Bai');

        $this->getJson('/api/v1/me/favorites/share', $headers)->assertOk()->assertJsonPath('data.token', null);
        $first = $this->postJson('/api/v1/me/favorites/share', [], $headers)->json('data.token');
        $this->assertSame($first, $this->postJson('/api/v1/me/favorites/share', [], $headers)->json('data.token'));

        $this->deleteJson('/api/v1/me/favorites/share', [], $headers)->assertOk()->assertJsonPath('data.token', null);

        $this->assertSame(0, FavoriteShare::query()->count());
        $this->guest()->getJson('/api/v1/shared/favorites/'.$first)->assertNotFound();
    }

    public function test_only_a_signed_in_account_can_create_or_switch_off_a_link(): void
    {
        $this->postJson('/api/v1/me/favorites/share')->assertUnauthorized();
        $this->deleteJson('/api/v1/me/favorites/share')->assertUnauthorized();
        $this->getJson('/api/v1/shared/favorites/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_a_disabled_accounts_link_no_longer_shows_anything(): void
    {
        [$owner, $headers] = $this->account('Owner');
        $this->favorite($owner, 'Bai');
        $token = $this->postJson('/api/v1/me/favorites/share', [], $headers)->json('data.token');

        $owner->update(['status' => 'inactive']);

        $this->guest()->getJson('/api/v1/shared/favorites/'.$token)->assertNotFound();
    }
}
