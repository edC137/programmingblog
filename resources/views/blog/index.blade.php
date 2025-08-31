@extends('app.app')

@section('mainClass', 'max-w-6xl mx-auto px-4 md:px-6 py-8')

@php use Illuminate\Support\Str;

@endphp

@section('content')
<section class=" py-6">
    <header class="mb-6">
        <h1 class="text-2xl md:text-3xl font-bold">Latest Posts</h1>
        <p class="text-gray-400 mt-1">Fresh tutorials, snippets, and articles.</p>
    </header>

    <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($posts as $post)
        @php

        $primaryCategory = $post->category->name ?? 'Uncategorized';
        $cover = $post->cover_image ?: null;
        $raw = $post->excerpt ?? $post->content_html ?? '';
        $excerpt = Str::limit(strip_tags($raw), 140);
        $date = optional($post->published_at ?: $post->created_at)->format('j M, Y');
        $words = str_word_count(strip_tags($raw));
        $minutes = max(1, (int) ceil($words / 200));
        $views = $post->views_count ?? null;
        @endphp

        <article class="relative bg-gray-800 rounded-xl overflow-hidden shadow-lg flex flex-col group">
            <div class="relative h-48 flex items-center justify-center">
                @if ($cover)
                <img src="{{ $cover }}" alt="{{ $post->title }}" class="absolute inset-0 w-full h-full object-cover"
                    loading="lazy">
                <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-black/10"></div>
                @else
                <div class="absolute inset-0 bg-gradient-to-br from-blue-500 to-indigo-600"></div>
                @endif

                <span class="absolute top-3 left-3 bg-black/30 text-white text-xs font-semibold px-3 py-1 rounded-full">
                    {{ $primaryCategory }}
                </span>
            </div>

            <div class="p-6 flex-grow flex flex-col">
                <h3 class="font-bold text-xl text-white line-clamp-2">
                    <a href="{{ route('post.show', $post->slug) }}" class="hover:underline">
                        {{ $post->title }}
                    </a>
                </h3>

                <p class="text-gray-400 mt-2 text-sm flex-grow line-clamp-3">
                    {{ $excerpt }}
                </p>

                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach ($post->tags->take(4) as $tag)
                    <a href="{{ route('blog.tag', $tag->slug) }}"
                        class="text-xs bg-blue-500/20 text-blue-300 px-2 py-1 rounded">
                        #{{ $tag->slug ?? Str::slug($tag->name) }}
                    </a>
                    @endforeach
                </div>

                <div class="mt-4 pt-4 border-t border-gray-700 flex justify-between items-center text-xs text-gray-400">
                    <p>{{ $date }}</p>
                    <div class="flex items-center space-x-4">
                        @if (!is_null($views))
                        <span class="flex items-center gap-1">
                            <i data-lucide="eye" class="w-4 h-4"></i> {{ number_format((int) $views) }}
                        </span>
                        @endif
                        <span class="flex items-center gap-1">
                            <i data-lucide="clock" class="w-4 h-4"></i> {{ $minutes }} min
                        </span>
                    </div>
                </div>
            </div>
        </article>
        @empty
        <p class="text-gray-400">No posts yet.</p>
        @endforelse
    </div>

    <div class="mt-8">
        {{ $posts->withQueryString()->links() }}
    </div>
</section>
<script src="https://unpkg.com/lucide@latest" defer></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (window.lucide?.createIcons) {
            window.lucide.createIcons();
        }
    });
</script>
@endsection