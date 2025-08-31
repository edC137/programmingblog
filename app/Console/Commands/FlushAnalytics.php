<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class FlushAnalytics extends Command
{
    protected $signature = 'analytics:flush';
    protected $description = 'Flush Redis counters into post_daily_metrics';

    public function handle()
    {
        // Views
        foreach (Redis::scan('views:*') as $k) {
            // k = views:{postId}:{Ymd}
            [, $postId, $ymd] = explode(':', $k);
            $date = Carbon::createFromFormat('Ymd', $ymd)->toDateString();
            $delta = (int) Redis::get($k);
            if ($delta <= 0) continue;

            DB::statement("
                INSERT INTO post_daily_metrics (post_id, date, views)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE views = views + VALUES(views)
            ", [$postId, $date, $delta]);

            Redis::del($k);
        }

        // Engaged seconds
        foreach (Redis::scan('engaged:*') as $k) {
            // k = engaged:{postId}:{Ymd}
            [, $postId, $ymd] = explode(':', $k);
            $date = Carbon::createFromFormat('Ymd', $ymd)->toDateString();
            $seconds = (int) (Redis::hget($k, 'seconds') ?? 0);
            if ($seconds <= 0) continue;

            DB::statement("
                INSERT INTO post_daily_metrics (post_id, date, engaged_seconds)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE engaged_seconds = engaged_seconds + VALUES(engaged_seconds)
            ", [$postId, $date, $seconds]);

            Redis::del($k);
        }

        // Votes (up/down deltas)
        foreach (Redis::scan('vote:delta:*') as $k) {
            [, , $postId] = explode(':', $k);
            $delta = Redis::hgetall($k);
            $up   = (int) ($delta['up']   ?? 0);
            $down = (int) ($delta['down'] ?? 0);
            if (!$up && !$down) { Redis::del($k); continue; }

            DB::statement("
                INSERT INTO post_daily_metrics (post_id, date, upvotes, downvotes)
                VALUES (?, CURRENT_DATE, ?, ?)
                ON DUPLICATE KEY UPDATE 
                    upvotes = upvotes + VALUES(upvotes),
                    downvotes = downvotes + VALUES(downvotes)
            ", [$postId, $up, $down]);

            Redis::del($k);
        }

        $this->info('Analytics flushed.');
    }
}
