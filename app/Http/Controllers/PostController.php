<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostVote;
use App\Models\PostBookmark;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redis;


class PostController extends Controller
{

/**
     * Display a listing of the resource.
     * GET /posts
     */
    public function index()
    {
       $posts = Post::with(['category', 'tags', 'user'])
        ->orderByRaw('COALESCE(published_at, created_at) DESC')
        ->paginate(3);

        return view('blog.index', compact('posts'));
    }

    /**
     * Show the form for creating a new resource.
     * GET /posts/create
     */
    public function create()
    {
        return view('posts.create');
    }

    /**
     * Store a newly created resource in storage.
     * POST /posts
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title'   => 'required|string|max:255',
            'content' => 'required|string',
        ]);

        $post = Post::create($validated);

        return redirect()->route('posts.show', $post)
                         ->with('success', 'Post created successfully.');
    }

    /**
     * Display the specified resource.
     * GET /posts/{post}
     */
    public function show(Post $post)
    {
        $post->load(['category', 'tags', 'techCategories']);
        
        $user = Auth::user();

         $userVote = 0;
        if ($user) {
            $userVote = (int) PostVote::where('post_id', $post->id)
                ->where('user_id', $user->id)
                ->value('vote') ?? 0;
        }

        
        // dd($user);
        $bookmarked = false;
        if ($user) {
            $key = "bm:user:{$user->id}";
            $redisHit = Redis::sismember($key, $post->id);
            if ($redisHit) {
                $bookmarked = true;
            } elseif ($redisHit === 0) {
                $bookmarked = PostBookmark::where('post_id', $post->id)
                    ->where('user_id', $user->id)
                    ->exists();
                // Optionally warm Redis for next time:
                if ($bookmarked) {
                    Redis::sadd($key, $post->id);
                }
            }
        }
        return view('blog.show', compact('post', 'bookmarked', 'userVote'));
    }

    /**
     * Show the form for editing the specified resource.
     * GET /posts/{post}/edit
     */
    public function edit(Post $post)
    {
        return view('posts.edit', compact('post'));
    }

    /**
     * Update the specified resource in storage.
     * PUT/PATCH /posts/{post}
     */
    public function update(Request $request, Post $post)
    {
        $validated = $request->validate([
            'title'   => 'required|string|max:255',
            'content' => 'required|string',
        ]);

        $post->update($validated);

        return redirect()->route('posts.show', $post)
                         ->with('success', 'Post updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     * DELETE /posts/{post}
     */
    public function destroy(Post $post)
    {
        $post->delete();

        return redirect()->route('posts.index')
                         ->with('success', 'Post deleted successfully.');
    }
}