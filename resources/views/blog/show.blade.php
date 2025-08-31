@extends('app.app')

@section('mainClass', 'max-w-4xl mx-auto px-4 md:px-6 py-8')

@php
use Illuminate\Support\Str;

$primaryCategory = $post->category->name ?? 'Uncategorized';
$cover = $post->cover_image ?: null;
$date = optional($post->published_at ?: $post->created_at)->format('j M, Y');
$author = $post->user->name ?? 'Unknown';
$bodyHtml = $post->content_html ?? nl2br(e($post->content_md));

$upCount = (int) ($post->upvotes_count ?? 0);
$downCount = (int) ($post->downvotes_count ?? 0);
$score = (int) ($post->score ?? ($upCount - $downCount));
$bmCount = (int) ($post->bookmarks_count ?? 0);
$userVote = (int) ($userVote ?? 0); // -1, 0, or +1
$bookmarked= (bool) ($bookmarked ?? false);
$views = $post->views_count ?? null;

@endphp

@section('content')
<article class="  overflow-hidden ">

    {{-- HEADER / HERO --}}
    <header class="relative">
        <div class="relative h-56 md:h-72">
            @if ($cover)
            <img src="{{ $cover }}" alt="{{ $post->title }}" class="absolute inset-0 w-full h-full object-cover"
                loading="lazy">
            <div class="absolute inset-0 bg-gradient-to-t from-black/70 to-black/20"></div>
            @else
            <div class="absolute inset-0 bg-gradient-to-br from-blue-500 to-indigo-600"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent"></div>
            @endif

            {{-- Category badge --}}
            <span
                class="absolute top-4 left-4 bg-black/40 backdrop-blur text-white text-xs font-semibold px-3 py-1 rounded-full">
                {{ $primaryCategory }}
            </span>

            {{-- Bookmark button (wire up later) --}}
            <button type="button" id="btnBookmark"
                class="absolute top-4 right-4 bg-black/35 hover:bg-black/50 text-white p-2 rounded-full transition-colors {{ $bookmarked ? 'ring-2 ring-amber-300' : '' }}"
                title="Bookmark" aria-pressed="{{ $bookmarked ? 'true' : 'false' }}">
                <i data-lucide="bookmark" class="w-5 h-5"></i>
            </button>
        </div>

        {{-- Title + meta --}}
        <div class="px-5 md:px-8 py-6">
            <h1 class="text-2xl md:text-3xl font-bold leading-tight">{{ $post->title }}</h1>

            <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-gray-400">
                <span class="flex items-center gap-1">
                    <i data-lucide="user" class="w-4 h-4"></i> {{ $author }}
                </span>
                <span class="flex items-center gap-1">
                    <i data-lucide="calendar" class="w-4 h-4"></i> {{ $date }}
                </span>

                @if(!is_null($views))
                <span class="flex items-center gap-1">
                    <i data-lucide="eye" class="w-4 h-4"></i> {{ number_format((int) $views) }}
                </span>
                @endif
            </div>
            <div class="mt-4 flex items-center gap-3">
                <button id="btnUp" type="button"
                    class="flex items-center gap-1 text-sm rounded px-2 py-1 transition
                           {{ $userVote === 1 ? 'bg-green-600 text-white' : 'bg-white/5 hover:bg-white/10 text-green-300' }}">
                    <i data-lucide="thumbs-up" class="w-4 h-4"></i>
                    <span id="upCount">{{ $upCount }}</span>
                </button>

                <button id="btnDown" type="button"
                    class="flex items-center gap-1 text-sm rounded px-2 py-1 transition
                           {{ $userVote === -1 ? 'bg-red-600 text-white' : 'bg-white/5 hover:bg-white/10 text-red-300' }}">
                    <i data-lucide="thumbs-down" class="w-4 h-4"></i>
                    <span id="downCount">{{ $downCount }}</span>
                </button>

                <span class="text-xs text-gray-400">Score: <strong id="score">{{ $score }}</strong></span>
            </div>
            <span class="ml-auto flex items-center gap-1 text-xs text-gray-400">
                <i data-lucide="bookmark" class="w-4 h-4"></i>
                <span id="bmCount">{{ $bmCount }}</span>
            </span>
        </div>

    </header>

    {{-- BODY --}}
    <div class="px-5 md:px-8 pb-8">
        {{-- If you use Tailwind Typography, these classes make content beautiful in dark mode.
        If not using the plugin, you can remove the 'prose*' classes. --}}
        <div class="prose prose-invert prose-headings:scroll-mt-24 max-w-none">
            {!! $bodyHtml !!}
        </div>

        {{-- TAGS + TECH CATEGORIES --}}
        <div class="mt-8 flex flex-wrap gap-2">
            @foreach ($post->tags as $tag)
            <a href="{{ url('/tags/'.$tag->slug) }}"
                class="text-xs bg-blue-500/20 text-blue-300 px-2 py-1 rounded hover:bg-blue-500/30 transition-colors">
                #{{ $tag->slug ?? Str::slug($tag->name) }}
            </a>
            @endforeach

            {{-- Tech categories (optional relation) --}}
            @if (method_exists($post, 'techCategories'))
            @foreach ($post->techCategories as $tech)
            <a href="{{ url('/tech/'.$tech->slug) }}"
                class="text-xs bg-green-500/20 text-green-300 px-2 py-1 rounded hover:bg-green-500/30 transition-colors">
                {{ $tech->name }}
            </a>
            @endforeach
            @endif
        </div>

        {{-- SECONDARY CATEGORIES (if you want to show all, not just the badge) --}}


        {{-- SHARE (optional) --}}
        <div class="mt-8 pt-6 border-t border-gray-800 flex items-center gap-3 text-sm text-gray-400">
            <span>Share:</span>
            @php $shareUrl = urlencode(request()->fullUrl()); $shareText = urlencode($post->title); @endphp
            <a class="hover:text-white" target="_blank" rel="noreferrer"
                href="https://twitter.com/intent/tweet?url={{ $shareUrl }}&text={{ $shareText }}">
                <i data-lucide="twitter" class="w-5 h-5"></i>
            </a>
            <a class="hover:text-white" target="_blank" rel="noreferrer"
                href="https://www.linkedin.com/sharing/share-offsite/?url={{ $shareUrl }}">
                <i data-lucide="linkedin" class="w-5 h-5"></i>
            </a>
        </div>
    </div>
</article>

{{-- Optional: previous/next (only if controller provides them) --}}
@isset($prevPost)
<div class="mt-8 text-left">
    <a href="{{ route('post.show', $prevPost) }}" class="text-sm text-blue-300 hover:underline">
        ← {{ $prevPost->title }}
    </a>
</div>
@endisset
<h1>
    Bookmark:
</h1>



@isset($nextPost)
<div class="mt-2 text-right">
    <a href="{{ route('post.show', $nextPost) }}" class="text-sm text-blue-300 hover:underline">
        {{ $nextPost->title }} →
    </a>
</div>
@endisset
@endsection

@push('scripts')
<script id="post-data" type="application/json">
    {!! json_encode([
        'id'         => $post->id,
        'csrf'       => csrf_token(),
        'isAuthed'   => auth()->check(),
        'bookmarked' => $bookmarked,
        'userVote'   => (int)($userVote ?? 0),
        'loginUrl'   => route('login'),
        'endpoints'  => [
            'vote'      => url("/posts/{$post->id}/vote"),
            'bookmark'  => url("/posts/{$post->id}/bookmark"),
            'view'      => url("/posts/{$post->id}/view"),
            'heartbeat' => url("/posts/{$post->id}/view/heartbeat")
        ]
    ], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}
</script>
<script src="https://unpkg.com/lucide@latest" defer></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (window.lucide?.createIcons) window.lucide.createIcons();
    });
    document.addEventListener('DOMContentLoaded', () => {
        if (window.lucide?.createIcons) window.lucide.createIcons();

        // ---- Load config from JSON blob ----
        const configEl = document.getElementById('post-data');
        if (!configEl) return;
        const config = JSON.parse(configEl.textContent);

        const postId = config.id;
        const csrf = config.csrf;
        const isAuthed = !!config.isAuthed;
        const loginUrl = config.loginUrl;
        const endpoints = config.endpoints || {};
        let currentVote = Number(config.userVote || 0);   // -1, 0, 1
        let bookmarked = !!config.bookmarked;

        // ---- Elements ----
        const btnUp = document.getElementById('btnUp');
        const btnDown = document.getElementById('btnDown');
        const upCount = document.getElementById('upCount');
        const downCount = document.getElementById('downCount');
        const scoreEl = document.getElementById('score');

        const btnBm = document.getElementById('btnBookmark');
        const bmCount = document.getElementById('bmCount');

        // ---- Helpers ----
        function jsonOrRedirect(res) {
            if (res.status === 401) {
                window.location.href = loginUrl;
                return;
            }
            // some endpoints may return 204
            if (res.status === 204) return Promise.resolve();
            return res.json().catch(() => undefined);
        }
        function headersJSON() {
            return {
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            };
        }
        function headersBasic() {
            return {
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
            };
        }

        // ---- Vote UI ----
        function setVoteClasses(v) {
            // v: -1, 0, 1
            if (!btnUp || !btnDown) return;

            const upOn = ['bg-green-600', 'text-white'];
            const upOff = ['bg-white/5', 'hover:bg-white/10', 'text-green-300'];
            const dnOn = ['bg-red-600', 'text-white'];
            const dnOff = ['bg-white/5', 'hover:bg-white/10', 'text-red-300'];

            // reset both to "off" first
            btnUp.classList.remove(...upOn); btnUp.classList.add(...upOff);
            btnDown.classList.remove(...dnOn); btnDown.classList.add(...dnOff);

            if (v === 1) {
                btnUp.classList.add(...upOn); btnUp.classList.remove(...upOff);
            } else if (v === -1) {
                btnDown.classList.add(...dnOn); btnDown.classList.remove(...dnOff);
            }
        }

        function updateVoteNumbers(prev, next) {
            // prev/next: -1,0,1
            if (!upCount || !downCount || !scoreEl) return;

            let up = parseInt(upCount.textContent || '0', 10);
            let dn = parseInt(downCount.textContent || '0', 10);

            if (prev === 1) up--;
            if (prev === -1) dn--;
            if (next === 1) up++;
            if (next === -1) dn++;

            upCount.textContent = String(Math.max(0, up));
            downCount.textContent = String(Math.max(0, dn));
            scoreEl.textContent = String(up - dn);
        }

        setVoteClasses(currentVote); // initial paint

        // ---- Vote handlers ----
        btnUp?.addEventListener('click', () => {
            if (!isAuthed) { window.location.href = loginUrl; return; }
            const next = currentVote === 1 ? 0 : 1;

            // Optimistic UI
            const prev = currentVote;
            updateVoteNumbers(prev, next);
            setVoteClasses(next);
            currentVote = next;

            const req = next === 0
                ? fetch(endpoints.vote, { method: 'DELETE', headers: headersBasic() }).then(jsonOrRedirect)
                : fetch(endpoints.vote, { method: 'POST', headers: headersJSON(), body: JSON.stringify({ vote: 1 }) }).then(jsonOrRedirect);

            req.catch(() => {
                // revert
                updateVoteNumbers(currentVote, prev);
                currentVote = prev; setVoteClasses(prev);
            });
        });

        btnDown?.addEventListener('click', () => {
            if (!isAuthed) { window.location.href = loginUrl; return; }
            const next = currentVote === -1 ? 0 : -1;

            const prev = currentVote;
            updateVoteNumbers(prev, next);
            setVoteClasses(next);
            currentVote = next;

            const req = next === 0
                ? fetch(endpoints.vote, { method: 'DELETE', headers: headersBasic() }).then(jsonOrRedirect)
                : fetch(endpoints.vote, { method: 'POST', headers: headersJSON(), body: JSON.stringify({ vote: -1 }) }).then(jsonOrRedirect);

            req.catch(() => {
                // revert
                updateVoteNumbers(currentVote, prev);
                currentVote = prev; setVoteClasses(prev);
            });
        });

        // ---- Bookmark ----
        function setBookmarkUI(on) {
            if (!btnBm) return;
            btnBm.classList.toggle('ring-2', on);
            btnBm.classList.toggle('ring-amber-300', on);
            btnBm.setAttribute('aria-pressed', on ? 'true' : 'false');
        }
        setBookmarkUI(bookmarked);

        btnBm?.addEventListener('click', () => {
            if (!isAuthed) { window.location.href = loginUrl; return; }

            const prev = bookmarked;
            const delta = prev ? -1 : 1;

            // optimistic UI
            setBookmarkUI(!prev);
            if (bmCount) {
                const current = parseInt(bmCount.textContent || '0', 10);
                bmCount.textContent = String(Math.max(0, current + delta));
            }

            const req = prev
                ? fetch(endpoints.bookmark, { method: 'DELETE', headers: headersBasic() }).then(jsonOrRedirect)
                : fetch(endpoints.bookmark, { method: 'POST', headers: headersBasic() }).then(jsonOrRedirect);

            req.then(() => { bookmarked = !prev; })
                .catch(() => {
                    // revert on failure
                    setBookmarkUI(prev);
                    if (bmCount) {
                        const current = parseInt(bmCount.textContent || '0', 10);
                        bmCount.textContent = String(Math.max(0, current - delta));
                    }
                });
        });

        // ---- Views: fire after ~3s visible; heartbeat every 15s ----
        const articleEl = document.querySelector('article');
        let viewedOnce = false;

        if (articleEl && 'IntersectionObserver' in window) {
            const io = new IntersectionObserver((entries) => {
                const visible = entries.some(e => e.isIntersecting && e.intersectionRatio > 0.5);
                if (visible && !viewedOnce) {
                    viewedOnce = true;
                    setTimeout(() => {
                        fetch(endpoints.view, { method: 'POST', headers: headersBasic() });
                    }, 3000);
                }
            }, { threshold: [0.5] });
            io.observe(articleEl);
        } else {
            // Fallback: send once on load
            fetch(endpoints.view, { method: 'POST', headers: headersBasic() });
        }

        const hbTimer = setInterval(() => {
            if (document.visibilityState !== 'visible') return;
            fetch(endpoints.heartbeat, {
                method: 'POST',
                headers: headersJSON(),
                body: JSON.stringify({ seconds: 15 })
            });
        }, 15000);

    });

</script>
@endpush