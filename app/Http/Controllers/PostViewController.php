<?php

namespace App\Http\Controllers;

use App\Support\FingerprintService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class PostViewController extends Controller
{
    public function ping(Request $r, int $postId)
    {
        // Call when post body is on screen >= N seconds (client-side debounce)
        $userId = $r->user()?->id;
        $fp = FingerprintService::forRequest($r, $userId);

        $ymd = now()->format('Ymd');
        $viewsKey = "views:$postId:$ymd";
        $uvKey = "uv:$postId:$ymd"; // HyperLogLog (approx unique)

        Redis::pipeline(function($p) use ($viewsKey, $uvKey, $fp) {
            $p->incr($viewsKey);
            $p->pfadd($uvKey, $fp);
        });

        // Optional: exact unique dedupe insert (can be queued if you like)
        try {
            DB::table('post_view_uniques')->insert([
                'post_id' => $postId,
                'date' => now()->toDateString(),
                'fingerprint' => $fp,
                'first_viewed_at' => now(),
            ]);

            DB::statement("
                INSERT INTO post_daily_metrics (post_id, date, unique_views)
                VALUES (?, CURRENT_DATE, 1)
                ON DUPLICATE KEY UPDATE unique_views = unique_views + 1
            ", [$postId]);
        } catch (\Throwable $e) {
            // duplicate unique → ignore
        }

        // Optional short-retention raw event (keep 7–30 days max)
        // DB::table('post_view_events')->insert([...]);

        return response()->json(['ok' => true]);
    }

    public function heartbeat(Request $r, int $postId)
    {
        // Client pings every 15s while reading; clamp per-hit to protect abuse
        $sec = (int) min(max($r->input('seconds', 0), 0), 30);
        if ($sec === 0) return response()->json(['ok' => true]);

        $ymd = now()->format('Ymd');
        Redis::hincrby("engaged:$postId:$ymd", 'seconds', $sec);

        return response()->json(['ok' => true]);
    }
}
