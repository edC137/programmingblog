<?php

use App\Models\Tag;
use App\Models\Post;
use App\Models\Category;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PostViewController;
use App\Http\Controllers\PostVoteController;
use App\Http\Controllers\PostBookmarkController;



// Route::get('/', function () {
//     return view('frontpage');
// });

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// GitHub OAuth
// Route::get('/auth/github/redirect', [AuthController::class, 'redirectGithub'])->name('github.redirect');
// Route::get('/auth/github/callback', [AuthController::class, 'callbackGithub'])->name('github.callback');

// Google OAuth
// Route::get('/auth/google/redirect', [AuthController::class, 'redirectGoogle'])->name('google.redirect');
// Route::get('/auth/google/callback', [AuthController::class, 'callbackGoogle'])->name('google.callback');

// Logout
Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout'); // 👈 small fix: use 'logout' not 'logo'


require __DIR__.'/auth.php';


// Route::get('/', function () {
//     // Use pagination so the index scales
//     $posts = Post::with(['categories', 'tags', 'user'])
//         ->latest()
//         ->paginate(12); // adjust per your design

//     return view('blog.index', compact('posts'));
// })->name('blog.index');

// Route::get('/post/{post}', function (Post $post) {
//     return view('blog.show', compact('post'));
// })->name('post.show');

Route::get('/', [PostController::class, 'index'])->name('blog.index');
Route::get('/post/{post:slug}', [PostController::class, 'show'])->name('post.show');

// Route::resource('posts', PostController::class)->except(['store']);


// Filter by category
Route::get('/category/{slug}', function (string $slug) {
    $category = Category::where('slug', $slug)->firstOrFail();

    $posts = Post::query()
        ->select(['id','title','slug','excerpt','cover_image','reading_time','published_at','category_id'])
        ->with(['category:id,name,slug,color,icon','tags:id,name,slug'])
        ->where('category_id', $category->id)
        ->orderByRaw('COALESCE(published_at, created_at) DESC')
        ->paginate(12);

    return view('blog.category', compact('category','posts'));
})->name('blog.category');

// Filter by tag
Route::get('/tag/{slug}', function (string $slug) {
    $tag = Tag::where('slug', $slug)->firstOrFail();

    $posts = Post::query()
        ->select(['id','title','slug','excerpt','cover_image','reading_time','published_at','category_id'])
        ->with(['category:id,name,slug,color,icon','tags:id,name,slug'])
        ->whereHas('tags', fn($q) => $q->where('slug', $slug))
        ->orderByRaw('COALESCE(published_at, created_at) DESC')
        ->paginate(12);

    return view('blog.tag', compact('tag','posts'));
})->name('blog.tag');


// Votes & bookmarks require login (Breeze session)
Route::middleware(['auth', 'throttle:60,1'])->group(function () {
    Route::post('/posts/{post}/vote', [PostVoteController::class, 'vote'])->name('posts.vote');
    Route::delete('/posts/{post}/vote', [PostVoteController::class, 'clear'])->name('posts.vote.clear');

    Route::post('/posts/{post}/bookmark', [PostBookmarkController::class, 'store'])->name('posts.bookmark');
    Route::delete('/posts/{post}/bookmark', [PostBookmarkController::class, 'destroy'])->name('posts.bookmark.destroy');
});


// Views can be tracked for guests too
Route::middleware(['throttle:240,1'])->group(function () {
    Route::post('/posts/{post}/view', [PostViewController::class, 'ping'])->name('posts.view');
    Route::post('/posts/{post}/view/heartbeat', [PostViewController::class, 'heartbeat'])->name('posts.view.heartbeat');
});