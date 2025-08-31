<?php

namespace App\Http\Controllers;

use App\Models\PostVote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;

class PostVoteController extends Controller
{
    public function vote(Request $r, int $postId)
    {
        $r->validate(['vote' => 'required|in:-1,1']);
        $userId = $r->user()?->id;
        abort_unless($userId, 401);

        $vote = (int) $r->input('vote');
        $keyUserPost = "vote:user:$userId:post:$postId";
        $prev = (int) (Redis::get($keyUserPost) ?? 0);

        if ($prev === $vote) {
            return response()->json(['changed' => false, 'vote' => $vote]);
        }

        // Apply deltas atomically
        Redis::pipeline(function ($p) use ($keyUserPost, $postId, $prev, $vote) {
            $p->setex($keyUserPost, 86400 * 7, $vote);
            $deltaKey = "vote:delta:$postId";
            if ($prev === 1)  $p->hincrby($deltaKey, 'up',   -1);
            if ($prev === -1) $p->hincrby($deltaKey, 'down', -1);
            if ($vote === 1)  $p->hincrby($deltaKey, 'up',    1);
            if ($vote === -1) $p->hincrby($deltaKey, 'down',  1);
        });

        // Authoritative upsert (sync is fine; or queue if you prefer)
        PostVote::updateOrCreate(
            ['post_id' => $postId, 'user_id' => $userId],
            ['vote' => $vote]
        );

        return response()->json(['changed' => true, 'vote' => $vote]);
    }

    public function clear(Request $r, int $postId)
    {
        $userId = $r->user()?->id;
        abort_unless($userId, 401);

        $keyUserPost = "vote:user:$userId:post:$postId";
        $prev = (int) (Redis::get($keyUserPost) ?? 0);

        Redis::pipeline(function ($p) use ($keyUserPost, $postId, $prev) {
            $p->del($keyUserPost);
            $deltaKey = "vote:delta:$postId";
            if ($prev === 1)  $p->hincrby($deltaKey, 'up',   -1);
            if ($prev === -1) $p->hincrby($deltaKey, 'down', -1);
        });

        PostVote::where(['post_id'=>$postId,'user_id'=>$userId])->delete();

        return response()->json(['cleared' => true]);
    }
}
