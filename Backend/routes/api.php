<?php

use App\Http\Controllers\Api\BrowserSocialAuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\FavoriteShareController;
use App\Http\Controllers\Api\FollowController;
use App\Http\Controllers\Api\MediaTokenController;
use App\Http\Controllers\Api\MobileSocialAuthController;
use App\Http\Controllers\Api\PasswordAuthController;
use App\Http\Controllers\Api\PhoneAuthController;
use App\Http\Controllers\Api\QrAuthController;
use App\Http\Controllers\Api\RecentHistoryController;
use App\Http\Controllers\Api\SocialAuthController;
use App\Http\Controllers\Api\SongReportController;
use App\Http\Controllers\Api\SubscriptionPlanController;
use App\Http\Controllers\Api\UserLibraryController;
use App\Http\Controllers\Api\UserPlaylistController;
use App\Http\Controllers\Api\UserUploadController;
use App\Http\Controllers\Api\VideoReportController;
use App\Http\Controllers\Api\VipCheckoutController;
use App\Http\Controllers\AudioController;
use App\Http\Controllers\VideoController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// API documentation is an internal admin tool. The `web` middleware is
// required here because the admin guard authenticates through the session.
Route::middleware(['web', 'auth:admin', 'admin.idle'])->group(function () {
    Route::get('/docs', function () {
        abort_unless(config('app.api_docs_enabled') || app()->environment('local'), 404);

        $response = response()->file(resource_path('api-docs/index.html'));
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    })->name('api.docs');

    Route::get('/docs/openapi.json', function () {
        abort_unless(config('app.api_docs_enabled') || app()->environment('local'), 404);

        $response = response()->file(resource_path('api-docs/openapi.json'));
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    })->name('api.docs.openapi');
});

Route::get('/health', function () {
    $database = 'not_configured';

    try {
        DB::connection('mongodb')->command(['ping' => 1]);
        $database = 'connected';
    } catch (Throwable) {
        $database = 'disconnected';
    }

    return response()->json([
        'status' => 'ok',
        'service' => 'melodify-api',
        'database' => $database,
        'timestamp' => now()->toISOString(),
    ]);
})->middleware('admin.timing');

Route::prefix('v1')->name('api.v1.')->middleware(['admin.timing', 'api.user.optional'])->group(function () {
    Route::get('/vip/payment-methods', [VipCheckoutController::class, 'methods'])
        ->name('vip.payment-methods.index');
    Route::post('/vip/payments/momo/ipn', [VipCheckoutController::class, 'momoIpn'])
        ->middleware('throttle:300,1,payment-ipn')
        ->name('vip.payments.momo.ipn');
    Route::get('/vip/payments/momo/return', [VipCheckoutController::class, 'momoReturn'])
        ->name('vip.payments.momo.return');
    Route::get('/vip/payments/vnpay/ipn', [VipCheckoutController::class, 'vnpayIpn'])
        ->middleware('throttle:300,1,payment-ipn')
        ->name('vip.payments.vnpay.ipn');
    Route::get('/vip/payments/vnpay/return', [VipCheckoutController::class, 'vnpayReturn'])
        ->name('vip.payments.vnpay.return');
    Route::post('/vip/payments/zalopay/callback', [VipCheckoutController::class, 'zalopayCallback'])
        ->middleware('throttle:300,1,payment-ipn')
        ->name('vip.payments.zalopay.callback');
    Route::get('/vip/payments/sepay/checkout/{paymentCode}', [VipCheckoutController::class, 'sePayCheckout'])
        ->where('paymentCode', '[A-Za-z0-9_-]{1,100}')
        ->middleware('throttle:30,1,sepay-checkout')
        ->name('vip.payments.sepay.checkout');
    Route::post('/vip/payments/sepay/ipn', [VipCheckoutController::class, 'sePayIpn'])
        ->middleware('throttle:300,1,payment-ipn')
        ->name('vip.payments.sepay.ipn');

    Route::post('/auth/social/browser/start', [BrowserSocialAuthController::class, 'start'])
        ->middleware('throttle:10,1');
    Route::post('/auth/social/browser/poll', [BrowserSocialAuthController::class, 'poll'])
        ->middleware('throttle:60,1');
    Route::post('/auth/social', [SocialAuthController::class, 'login'])
        ->middleware('throttle:20,1')
        ->name('auth.social');
    Route::post('/auth/social/exchange', [SocialAuthController::class, 'exchange'])
        ->middleware('throttle:10,1')
        ->name('auth.social.exchange');
    Route::post('/auth/social/exchange-ticket', [MobileSocialAuthController::class, 'exchangeTicket'])
        ->middleware('throttle:10,1')
        ->name('auth.social.exchange-ticket');
    Route::post('/auth/login', [PasswordAuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('auth.login');
    Route::post('/auth/register', [PasswordAuthController::class, 'register'])
        ->middleware('throttle:5,1,password-register:')->name('auth.register');
    Route::post('/auth/password/forgot', [PasswordAuthController::class, 'requestPasswordReset'])
        ->middleware('throttle:5,1,password-forgot:')
        ->name('auth.password.forgot');
    Route::post('/auth/password/verify-otp', [PasswordAuthController::class, 'verifyPasswordResetOtp'])
        ->middleware('throttle:10,1,password-verify:')
        ->name('auth.password.verify-otp');
    Route::post('/auth/password/reset', [PasswordAuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1,password-reset:')
        ->name('auth.password.reset');
    Route::post('/auth/{provider}', [SocialAuthController::class, 'login'])
        ->whereIn('provider', ['google', 'facebook'])
        ->middleware('throttle:20,1')
        ->name('auth.provider');
    Route::post('/auth/phone/request-otp', [PhoneAuthController::class, 'requestOtp'])
        ->middleware('throttle:5,1,phone-request:')
        ->name('auth.phone.request-otp');
    Route::post('/auth/phone/verify', [PhoneAuthController::class, 'verify'])
        ->middleware('throttle:10,1,phone-verify:')
        ->name('auth.phone.verify');
    Route::post('/auth/qr/start', [QrAuthController::class, 'start'])
        ->middleware('throttle:20,1')
        ->name('auth.qr.start');
    Route::get('/auth/qr/{sessionId}/status', [QrAuthController::class, 'status'])
        ->middleware('throttle:60,1')
        ->name('auth.qr.status');

    Route::middleware('api.user')->group(function () {
        Route::post('/me/library/import', [UserLibraryController::class, 'import'])->middleware('throttle:20,1')->name('me.library.import');
        Route::post('/artists/{identifier}/follow', [FollowController::class, 'artist'])->middleware('throttle:60,1')->name('artists.follow');
        Route::post('/users/{identifier}/follow', [FollowController::class, 'user'])->middleware('throttle:60,1')->name('users.follow');
        Route::get('/auth/me', [SocialAuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/media-token', [MediaTokenController::class, 'store'])
            ->middleware('throttle:60,1')
            ->name('auth.media-token');
        Route::post('/auth/logout', [SocialAuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/qr/scan', [QrAuthController::class, 'scan'])
            ->middleware('throttle:20,1')
            ->name('auth.qr.scan');
        Route::post('/auth/qr/approve', [QrAuthController::class, 'approve'])
            ->middleware('throttle:20,1')
            ->name('auth.qr.approve');
        Route::post('/vip/checkout', [VipCheckoutController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('vip.checkout');
        Route::get('/vip/transactions', [VipCheckoutController::class, 'index'])
            ->name('vip.transactions.index');
        Route::get('/vip/transactions/{paymentCode}', [VipCheckoutController::class, 'show'])
            ->where('paymentCode', '[A-Za-z0-9_-]{1,100}')
            ->middleware('throttle:60,1')
            ->name('vip.transactions.show');
        Route::get('/me/playlists', [UserPlaylistController::class, 'index'])->name('me.playlists.index');
        Route::post('/me/playlists', [UserPlaylistController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('me.playlists.store');
        Route::post('/me/playlists/{playlistId}', [UserPlaylistController::class, 'update'])
            ->middleware('throttle:20,1')
            ->name('me.playlists.update');
        Route::delete('/me/playlists/{playlistId}', [UserPlaylistController::class, 'destroy'])
            ->middleware('throttle:20,1')
            ->name('me.playlists.destroy');
        Route::post('/me/playlists/{playlistId}/songs', [UserPlaylistController::class, 'addSongs'])
            ->middleware('throttle:30,1')
            ->name('me.playlists.songs.store');
        Route::get('/me/uploads', [UserUploadController::class, 'index'])->name('me.uploads.index');
        Route::post('/me/uploads/stage', [UserUploadController::class, 'stageAudio'])
            ->middleware('throttle:5,1')
            ->name('me.uploads.stage');
        Route::delete('/me/uploads/stage/{uploadToken}', [UserUploadController::class, 'destroyStage'])
            ->where('uploadToken', '[A-Za-z0-9]+')
            ->name('me.uploads.stage.destroy');
        Route::post('/me/uploads', [UserUploadController::class, 'store'])
            ->middleware('throttle:5,1')
            ->name('me.uploads.store');
    });

    Route::get('/me/library', [UserLibraryController::class, 'index'])->name('me.library');
    Route::get('/me/recent', [RecentHistoryController::class, 'index'])->middleware('throttle:120,1,recent')->name('me.recent.index');
    Route::post('/me/recent', [RecentHistoryController::class, 'store'])->middleware('throttle:120,1,recent')->name('me.recent.store');
    Route::delete('/me/recent', [RecentHistoryController::class, 'destroy'])->middleware('throttle:60,1,recent')->name('me.recent.destroy');
    Route::get('/users/{identifier}', [FollowController::class, 'show'])->name('users.show');
    Route::get('/search', [CatalogController::class, 'search'])->middleware('throttle:60,1,search')->name('search');

    Route::get('/topics', [CatalogController::class, 'topics'])->middleware('throttle:240,1,catalog')->name('topics.index');
    Route::get('/topics/{slug}', [CatalogController::class, 'topic'])->middleware('throttle:240,1,catalog')->name('topics.show');
    Route::get('/genres', [CatalogController::class, 'genres'])->middleware('throttle:240,1,catalog')->name('genres.index');
    Route::get('/genres/{slug}', [CatalogController::class, 'genre'])->middleware('throttle:240,1,catalog')->name('genres.show');
    Route::get('/for-you/artists', [CatalogController::class, 'forYouArtists'])->middleware('throttle:240,1,catalog')->name('for-you.artists');
    Route::get('/for-you/song', [CatalogController::class, 'forYouSong'])->middleware('throttle:240,1,catalog')->name('for-you.song');
    Route::get('/banners', [CatalogController::class, 'banners'])->middleware('throttle:240,1,catalog')->name('banners.index');
    Route::get('/banners/{slug}', [CatalogController::class, 'banner'])->middleware('throttle:240,1,catalog')->name('banners.show');
    Route::get('/albums', [CatalogController::class, 'albums'])->middleware('throttle:240,1,catalog')->name('albums.index');
    Route::post('/albums/{slug}/favorite', [CatalogController::class, 'toggleAlbumFavorite'])
        ->middleware(['api.user', 'throttle:60,1'])
        ->name('albums.favorite');
    Route::post('/albums/{slug}/share', [CatalogController::class, 'recordAlbumShare'])
        ->middleware('throttle:60,1')
        ->name('albums.share');
    Route::get('/albums/{slug}', [CatalogController::class, 'album'])->middleware('throttle:240,1,catalog')->name('albums.show');
    Route::get('/artists', [CatalogController::class, 'artists'])->middleware('throttle:240,1,catalog')->name('artists.index');
    Route::get('/artists/trending', [CatalogController::class, 'trendingArtists'])->middleware('throttle:240,1,catalog')->name('artists.trending');
    Route::post('/artists/{slug}/view', [CatalogController::class, 'recordArtistView'])
        ->middleware(['api.user.optional', 'throttle:60,1,artist-view'])
        ->name('artists.view');
    Route::get('/artists/{slug}', [CatalogController::class, 'artist'])->middleware('throttle:240,1,catalog')->name('artists.show');
    Route::get('/playlists', [CatalogController::class, 'playlists'])->middleware('throttle:240,1,catalog')->name('playlists.index');
    Route::get('/playlists/{slug}', [CatalogController::class, 'playlist'])->middleware('throttle:240,1,catalog')->name('playlists.show');
    Route::post('/playlists/{slug}/favorite', [CatalogController::class, 'togglePlaylistFavorite'])
        ->middleware(['api.user', 'throttle:60,1'])
        ->name('playlists.favorite');
    Route::post('/playlists/{slug}/share', [CatalogController::class, 'recordPlaylistShare'])
        ->middleware('throttle:60,1')
        ->name('playlists.share');
    Route::get('/charts', [CatalogController::class, 'charts'])->middleware('throttle:240,1,catalog')->name('charts.index');
    Route::post('/charts/{slug}/share', [CatalogController::class, 'recordChartShare'])
        ->middleware('throttle:60,1')
        ->name('charts.share');
    Route::get('/charts/{slug}', [CatalogController::class, 'chart'])->middleware('throttle:240,1,catalog')->name('charts.show');
    Route::get('/subscription-plans', [SubscriptionPlanController::class, 'index'])->name('subscription-plans.index');
    Route::get('/home/bootstrap', [CatalogController::class, 'homeBootstrap'])->middleware('throttle:240,1,catalog')->name('home.bootstrap');
    Route::get('/home/discovery', [CatalogController::class, 'homeDiscovery'])->middleware('throttle:240,1,catalog')->name('home.discovery');
    Route::get('/songs', [CatalogController::class, 'songs'])->middleware('throttle:240,1,catalog')->name('songs.index');
    Route::get('/songs/popular', [CatalogController::class, 'popularSongs'])->middleware('throttle:240,1,catalog')->name('songs.popular');
    Route::middleware(['api.user', 'throttle:30,1,favorite-share'])->group(function () {
        Route::get('/me/favorites/share', [FavoriteShareController::class, 'show'])->name('me.favorites.share.show');
        Route::post('/me/favorites/share', [FavoriteShareController::class, 'store'])->name('me.favorites.share.store');
        Route::delete('/me/favorites/share', [FavoriteShareController::class, 'destroy'])->name('me.favorites.share.destroy');
    });
    Route::get('/shared/favorites/{token}', [CatalogController::class, 'sharedFavorites'])
        ->where('token', '[A-Za-z0-9]{32}')
        ->middleware('throttle:240,1,catalog')
        ->name('shared.favorites');
    Route::get('/favorites/songs', [CatalogController::class, 'favoriteSongs'])
        ->middleware('api.user')
        ->name('favorites.songs');
    Route::post('/favorites/songs/reorder', [CatalogController::class, 'reorderFavoriteSongs'])
        ->middleware(['api.user', 'throttle:30,1'])
        ->name('favorites.songs.reorder');
    // These proxy whole audio/video files through our server, so one visitor must not be able to pull them without limit.
    // The limit is generous because players seek with many range requests.
    Route::get('/songs/external/{externalId}/audio', [AudioController::class, 'streamExternal'])
        ->where('externalId', '[A-Za-z0-9]{4,80}')
        ->middleware(['api.user.optional', 'throttle:300,1,media-stream'])
        ->name('songs.external-audio');
    Route::get('/songs/{slug}/audio', [AudioController::class, 'stream'])
        ->middleware(['api.user.optional', 'throttle:300,1,media-stream'])
        ->name('songs.audio');
    Route::post('/songs/{slug}/view', [CatalogController::class, 'recordSongView'])
        ->middleware(['api.user.optional', 'throttle:120,1,song-view'])
        ->name('songs.view');
    Route::post('/songs/{slug}/favorite', [CatalogController::class, 'toggleSongFavorite'])
        ->middleware(['api.user', 'throttle:60,1'])
        ->name('songs.favorite');
    Route::post('/songs/{slug}/share', [CatalogController::class, 'recordSongShare'])
        ->middleware('throttle:60,1')
        ->name('songs.share');
    Route::post('/songs/{slug}/report', [SongReportController::class, 'store'])
        ->middleware(['api.user.optional', 'throttle:10,1'])
        ->name('songs.report');
    Route::get('/songs/{slug}/lyrics', [CatalogController::class, 'lyrics'])->middleware('throttle:240,1,catalog')->name('songs.lyrics');
    Route::get('/songs/{slug}', [CatalogController::class, 'song'])->middleware('throttle:240,1,catalog')->name('songs.show');
    Route::get('/videos', [CatalogController::class, 'videos'])->middleware('throttle:240,1,catalog')->name('videos.index');
    Route::post('/videos/{slug}/view', [CatalogController::class, 'recordVideoView'])
        ->middleware('throttle:60,1')
        ->name('videos.view');
    Route::post('/videos/{slug}/favorite', [CatalogController::class, 'toggleVideoFavorite'])
        ->middleware(['api.user', 'throttle:60,1'])
        ->name('videos.favorite');
    Route::post('/videos/{slug}/share', [CatalogController::class, 'recordVideoShare'])
        ->middleware('throttle:60,1')
        ->name('videos.share');
    Route::post('/videos/{slug}/report', [VideoReportController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('videos.report');
    Route::get('/videos/{slug}/download', [VideoController::class, 'download'])->middleware('throttle:300,1,media-stream')->name('videos.download');
    Route::get('/videos/{slug}/stream', [VideoController::class, 'stream'])->middleware('throttle:300,1,media-stream')->name('videos.stream');
    Route::get('/videos/{slug}', [CatalogController::class, 'video'])->middleware('throttle:240,1,catalog')->name('videos.show');
});
