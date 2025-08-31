<?php

namespace App\Http\Controllers;

use App\Models\PostBookmark;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class PostBookmarkController extends Controller
{
    public function store(Request $r, int $postId)
    {
       $userId = $r->user()?->id;
    abort_unless($userId, 401);

    // 1) Durable state in DB
    PostBookmark::updateOrCreate(['post_id' => $postId, 'user_id' => $userId], []);

    // 2) Cache for fast reads
    Redis::sadd("bm:user:$userId", $postId);

    // 3) Driver-agnostic metrics (today in app TZ)
    $today = now(config('app.timezone'))->toDateString();

    DB::transaction(function () use ($postId, $today) {
        // Ensure row exists (no vendor-specific SQL)
        DB::table('post_daily_metrics')->updateOrInsert(
            ['post_id' => $postId, 'date' => $today],
            [] // leave counts as-is if it exists; otherwise defaults apply
        );

        // Increment safely
        DB::table('post_daily_metrics')
            ->where('post_id', $postId)
            ->where('date', $today)
            ->increment('bookmarks', 1);
    });

    return response()->json(['bookmarked' => true]);
    }

    public function destroy(Request $r, int $postId)
    {
        $userId = $r->user()?->id;
    abort_unless($userId, 401);

    $deleted = PostBookmark::where(['post_id' => $postId, 'user_id' => $userId])->delete();

    // Keep cache in sync even if metrics step fails
    Redis::srem("bm:user:$userId", $postId);

    if ($deleted) {
        $today = now(config('app.timezone'))->toDateString();

        DB::transaction(function () use ($postId, $today) {
            // Ensure row exists so decrement target is present
            DB::table('post_daily_metrics')->updateOrInsert(
                ['post_id' => $postId, 'date' => $today],
                []
            );

            // Decrement but never below zero (SQLite-friendly)
            DB::table('post_daily_metrics')
                ->where('post_id', $postId)
                ->where('date', $today)
                ->where('bookmarks', '>', 0)
                ->decrement('bookmarks', 1);
        });
    }

    return response()->json(['bookmarked' => false]);
    }
}
