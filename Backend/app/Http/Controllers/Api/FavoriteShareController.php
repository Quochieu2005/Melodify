<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FavoriteShare;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The signed-in account switches its favorites share link on and off. */
class FavoriteShareController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->answer($this->current($request)?->token);
    }

    /** The same link every time until it is switched off, so links already sent keep working. */
    public function store(Request $request): JsonResponse
    {
        $share = $this->current($request)
            ?? FavoriteShare::query()->create(['user_id' => (string) $request->user()->getKey(), 'token' => Str::random(32)]);

        return $this->answer($share->token);
    }

    public function destroy(Request $request): JsonResponse
    {
        FavoriteShare::query()->where('user_id', (string) $request->user()->getKey())->delete();

        return $this->answer(null);
    }

    private function current(Request $request): ?FavoriteShare
    {
        return FavoriteShare::query()->where('user_id', (string) $request->user()->getKey())->first();
    }

    private function answer(?string $token): JsonResponse
    {
        return response()->json(['data' => ['token' => $token]])->header('Cache-Control', 'private, no-store');
    }
}
