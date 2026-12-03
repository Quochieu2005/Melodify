<?php

namespace Tests\Feature\Api;

use App\Models\Playlist;
use App\Models\PlaylistFavorite;
use App\Models\PlaylistSong;
use App\Models\Song;
use App\Models\SongPlayEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MostPlayedPlaylistsTest extends TestCase
{
    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prefix = 'test_most_played_'.bin2hex(random_bytes(8)).'_';
        config(['database.connections.mongodb.prefix' => $this->prefix]);
        DB::purge('mongodb');
        Cache::store('file')->put('api:catalog-content-revision:v1', 'test-'.bin2hex(random_bytes(6)));
    }

    protected function tearDown(): void
    {
        try {
            $connection = DB::connection('mongodb');
            if ($connection->getTablePrefix() === $this->prefix && preg_match('/^test_most_played_[a-f0-9]{16}_$/', $this->prefix)) {
                foreach (['playlists', 'playlist_songs', 'songs', 'song_play_events', 'playlist_favorites'] as $collection) {
                    $connection->getCollection($collection)->drop();
                }
            }
            DB::purge('mongodb');
        } finally {
            parent::tearDown();
        }
    }

    private function playlist(string $name, int $plays, string $visibility = 'public'): void
    {
        $playlist = Playlist::query()->create(['name' => $name, 'slug' => Str::slug($name), 'status' => 'active', 'visibility' => $visibility]);
        $song = Song::query()->create(['title' => 'Song of '.$name, 'slug' => Str::slug('song '.$name), 'status' => 'published']);
        PlaylistSong::query()->create(['playlist_id' => (string) $playlist->getKey(), 'song_id' => (string) $song->getKey(), 'position' => 1]);
        for ($i = 0; $i < $plays; $i++) {
            SongPlayEvent::query()->create(['song_id' => (string) $song->getKey(), 'started_at' => now(), 'visitor_id' => 'v'.$i]);
        }
    }

    public function test_the_home_page_lists_public_playlists_by_how_much_their_songs_are_listened_to(): void
    {
        $this->playlist('Few Listens', 2);
        $this->playlist('Many Listens', 5);
        $this->playlist('Nobody Listened', 0);
        $this->playlist('Private Hit', 9, 'private');
        $this->playlist('Unlisted Hit', 9, 'unlisted');

        $rows = $this->getJson('/api/v1/home/bootstrap')->assertOk()->json('data.most_played_playlists');

        $this->assertSame(['Many Listens', 'Few Listens'], array_column($rows, 'name'));
        $this->assertSame(1, $rows[0]['song_count']);
    }

    public function test_the_home_page_lists_public_playlists_by_how_many_people_favorited_them(): void
    {
        foreach (['Loved' => [3, 'public'], 'Liked' => [1, 'public'], 'Ignored' => [0, 'public'], 'Secret' => [5, 'private']] as $name => [$favorites, $visibility]) {
            $playlist = Playlist::query()->create(['name' => $name, 'slug' => Str::slug($name), 'status' => 'active', 'visibility' => $visibility]);
            for ($i = 0; $i < $favorites; $i++) {
                PlaylistFavorite::query()->create(['playlist_id' => (string) $playlist->getKey(), 'user_id' => 'user-'.$i]);
            }
        }

        $rows = $this->getJson('/api/v1/home/bootstrap')->assertOk()->json('data.most_favorited_playlists');

        $this->assertSame(['Loved', 'Liked'], array_column($rows, 'name'));
    }

    public function test_with_no_listens_yet_the_list_is_empty(): void
    {
        $this->playlist('Quiet', 0);

        $this->getJson('/api/v1/home/bootstrap')->assertOk()->assertJsonPath('data.most_played_playlists', []);
    }
}
