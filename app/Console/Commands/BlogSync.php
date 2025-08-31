<?php

namespace App\Console\Commands;

use App\Models\Tag;
use App\Models\Post;
use App\Models\User;
use App\Models\Category;
use Illuminate\Support\Str;
use App\Models\TechCategory;
use App\Services\ImagePipeline;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\CommonMark\MarkdownConverter;
use Spatie\YamlFrontMatter\YamlFrontMatter;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;

class BlogSync extends Command
{
   protected $signature = 'blog:sync {--dry} {--only=} {--force : Reprocess even if unchanged}';

public function handle(): int
{
    $index = $this->buildPostIndexFromDb();
    $baseUrl = url('/post'); // change if your show route differs   
    $dry   = (bool) $this->option('dry');
    $only  = $this->option('only');
    $force = (bool) $this->option('force');
    $email = 'test@mail.com';
    $authorId = User::where('email', $email)->value('id');
    // dd($authorId);
    $disk  = Storage::disk('posts');

    $stats = [
        'posts_created' => 0,
        'posts_updated' => 0,
        'posts_skipped' => 0,
        'cats_created'  => 0,
        'tags_created'  => 0,
        'tech_created'  => 0,
    ];
        $files = $this->listMarkdown($disk, $only);

        // Markdown -> HTML (no front-matter ext here)
        $env = new Environment([
            'heading_permalink' => [
            'insert' => 'after',     // where to insert the link icon
            'symbol' => '',          // empty symbol to hide the icon, keep ids
            'id_prefix' => '',
            'fragment_prefix' => '',
        ],
        ]);
        $env->addExtension(new CommonMarkCoreExtension());
        $converter = new MarkdownConverter($env);

        $img = new ImagePipeline(postsDisk: 'posts', publicDisk: 'images_public');
        // If you implemented setDry() on ImagePipeline, uncomment:
        // $img->setDry($dry);

        $errors = 0;

        foreach ($files as $path) {
    try {
        $mdRaw = $disk->get($path);
        $sha = sha1($mdRaw);
        $sourcePath = 'posts://'.$path;

        $existing = Post::where('source_path', $sourcePath)->first();

        if ($existing && $existing->source_sha === $sha && !$force) {
            $stats['posts_skipped']++;
            $this->line("= SKIP (unchanged) {$path}");
            continue;
        }

        // --- parse front matter + body (Spatie) ---
        $parsed    = YamlFrontMatter::parse($mdRaw);
        $front     = (array) $parsed->matter();
        $markdown  = $parsed->body();
        $markdown = $this->rewriteWikiLinks($markdown, $index, $baseUrl);

        // --- Cover (URL null if absent) ---
        $coverUrl = null;
        if (!empty($front['cover_image'])) {
            [$coverUrl/*,$coverThumb*/] = array_slice(
                (new ImagePipeline('posts','images_public'))->processCover($front['cover_image']),
                0, 2
            );
        }
        
        // --- Render final HTML from processed Markdown ---
        // $html = (string) $converter->convert($markdownProcessed);
        
        
        
        
                // // --- Inline images: rewrite to .webp + mirror ---
                //         [$markdownProcessed] = $img->rewriteAndProcessInlineImages($markdown);
        // --- Inline images -> webp + rewrite ---
        [$markdownProcessed] = (new ImagePipeline('posts','images_public'))
            ->rewriteAndProcessInlineImages($markdown);

        // --- Render HTML ---
        $html = (string) $this->makeCommonMark()->convert($markdownProcessed);

        // --- Category (and count new creates) ---
        [$category, $catCreated] = $this->upsertCategoryByNameWithCount($front['category'] ?? 'Uncategorized', $dry);
        $stats['cats_created'] += $catCreated;

        // --- Build payload ---
        $payload = [
            'author_id'    => $authorId,
            'title'        => $front['title'] ?? pathinfo($path, PATHINFO_FILENAME),
            'slug'         => Str::slug($front['slug'] ?? pathinfo($path, PATHINFO_FILENAME)),
            'category_id'  => $category?->id, // null in dry if would-create
            'excerpt'      => $front['excerpt'] ?? null,
            'content_md'   => $markdownProcessed,
            'content_html' => $html,
            'published_at' => $front['published_at'] ?? null,
            'reading_time' => $this->estimateReadingTime($markdownProcessed),
            'difficulty'   => $front['difficulty'] ?? null,
            'cover_image'  => $coverUrl,   // null if none specified
            'source_path'  => $sourcePath,
            'source_sha'   => $sha,
        ];

        if ($dry) {
            // Predict tags/tech creations without writing
            [$tagIds, $newTags]   = $this->ensureTagIds($front['tags'] ?? [], true);
            [$techIds, $newTechs] = $this->ensureTechCategoryIds($front['tech_categories'] ?? [], true);
            $stats['tags_created'] += $newTags;
            $stats['tech_created'] += $newTechs;

            if ($existing) {
                $this->warn("~ DRY would UPDATE {$path} (slug: {$payload['slug']})");
            } else {
                $this->warn("~ DRY would CREATE {$path} (slug: {$payload['slug']})");
            }
            continue; // no DB writes
        }

        // --- Do the real DB work (this will update updated_at automatically) ---
        DB::transaction(function () use (&$stats, $existing, $payload, $front) {
            $payload['slug'] = $this->uniqueSlug($payload['slug'], $existing?->id);

            if ($existing) {
                $existing->fill($payload)->save();  // updated_at bumps here
                $post = $existing;
                $stats['posts_updated']++;
            } else {
                $post = Post::create($payload);
                $stats['posts_created']++;
            }

            // Tags (count newly created)
            [$tagIds, $newTags] = $this->ensureTagIds($front['tags'] ?? [], false);
            $stats['tags_created'] += $newTags;
            $post->tags()->sync($tagIds);

            // Tech categories (count newly created)
            [$techIds, $newTechs] = $this->ensureTechCategoryIds($front['tech_categories'] ?? [], false);
            $stats['tech_created'] += $newTechs;
            $post->techCategories()->sync($techIds);
        });

        $this->info("+ Synced {$path}");
            } catch (\Throwable $e) {
                $errors++;
                $this->error("! {$path}: ".$e->getMessage());
            }
        }

        if ($errors) {
            $this->error("Completed with {$errors} error(s).");
            return 1;
        }
        $this->line(sprintf(
            "Posts — created: %d, updated: %d, skipped: %d",
            $stats['posts_created'],
            $stats['posts_updated'],
            $stats['posts_skipped'],
        ));
        $this->line(sprintf(
            "New taxonomy — categories: %d, tags: %d, tech: %d",
            $stats['cats_created'],
            $stats['tags_created'],
            $stats['tech_created'],
        ));

        $this->line('Done.');
        return 0;
    }

    private function listMarkdown($disk, ?string $only): array
    {
        if ($only) return [$only];
        return collect($disk->allFiles())
            ->filter(fn($p) => Str::endsWith(Str::lower($p), '.md'))
            ->sort()
            ->values()
            ->all();
    }

    private function estimateReadingTime(string $markdown): int
    {
        $words = str_word_count(strip_tags($markdown));
        return max(1, (int) ceil($words / 200));
    }

    private function makeCommonMark(): \League\CommonMark\MarkdownConverter
    {
        $env = new \League\CommonMark\Environment\Environment([]);
        $env->addExtension(new \League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension());
        return new \League\CommonMark\MarkdownConverter($env);
    }


    private function upsertCategoryByNameWithCount(?string $name, bool $dry): array
    {
        $name = $name ?: 'Uncategorized';
        $slug = Str::slug($name);

        $existing = Category::where('slug', $slug)->first();
        if ($dry) {
            // would create?
            return [$existing, $existing ? 0 : 1];
        }

        $cat = Category::firstOrCreate(['slug' => $slug], ['name' => $name]);
        if ($cat->name !== $name) { $cat->name = $name; $cat->save(); }
        return [$cat, (int) $cat->wasRecentlyCreated];
    }

    private function ensureTagIds(array $names, bool $dry): array
    {
        $ids = [];
        $created = 0;

        foreach ($names as $n) {
            if (!filled($n)) continue;
            $slug = Str::slug($n);

            $existing = Tag::where('slug', $slug)->first();
            if ($dry) {
                if (!$existing) $created++;
                if ($existing) $ids[] = $existing->id; // IDs only for display if present
                continue;
            }

            $tag = Tag::firstOrCreate(['slug' => $slug], ['name' => $n]);
            if ($tag->name !== $n) { $tag->name = $n; $tag->save(); }
            $created += (int) $tag->wasRecentlyCreated;
            $ids[] = $tag->id;
        }

        return [$ids, $created];
    }

    private function ensureTechCategoryIds(array $names, bool $dry): array
    {
        $ids = [];
        $created = 0;

        foreach ($names as $n) {
            if (!filled($n)) continue;
            $slug = Str::slug($n);

            $existing = TechCategory::where('slug', $slug)->first();
            if ($dry) {
                if (!$existing) $created++;
                if ($existing) $ids[] = $existing->id;
                continue;
            }

            $tech = TechCategory::firstOrCreate(['slug' => $slug], ['name' => $n]);
            if ($tech->name !== $n) { $tech->name = $n; $tech->save(); }
            $created += (int) $tech->wasRecentlyCreated;
            $ids[] = $tech->id;
        }

        return [$ids, $created];
    }


    private function uniqueSlug(string $base, ?int $ignoreId = null): string
    {
        $base = $base ?: 'post';
        $slug = $base;
        $i = 2;

        while (
            Post::where('slug', $slug)
                ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$i;
            $i++;
        }
        return $slug;
    }

    private function buildPostIndexFromDb(): array
{
    // Keys we’ll accept when resolving [[Target]]:
    // - exact slug
    // - title (case-insensitive)
    // - filename (from source_path, without extension)
    $index = [];

    Post::query()->get(['slug','title','source_path'])->each(function ($p) use (&$index) {
        $index[strtolower($p->slug)] = $p->slug;

        if ($p->title) {
            $index[strtolower($p->title)] = $p->slug;
        }

        if ($p->source_path && str_starts_with($p->source_path, 'posts://')) {
            $rel = substr($p->source_path, 8);
            $base = pathinfo($rel, PATHINFO_FILENAME);
            $index[strtolower($base)] = $p->slug;
        }
    });

    return $index;
    }

    private function rewriteWikiLinks(string $md, array $index, string $baseUrl): string
    {
        // [[Target]], [[Target|Alias]], [[Target#Heading]], [[Target#Heading|Alias]]
        $pattern = '/\[\[([^\]\|#]+)(?:#([^\]\|]+))?(?:\|([^\]]+))?\]\]/u';

        return preg_replace_callback($pattern, function ($m) use ($index, $baseUrl) {
            $target  = trim($m[1]);
            $heading = isset($m[2]) ? trim($m[2]) : null;
            $alias   = isset($m[3]) ? trim($m[3]) : null;

            // Resolve to a slug using DB-built index; fall back to slugify
            $key = strtolower($target);
            $slug = $index[$key] ?? \Illuminate\Support\Str::slug($target);

            $label = $alias ?: $target;
            $fragment = $heading ? '#'.$this->slugFragment($heading) : '';

            return '['.$label.']('.rtrim($baseUrl,'/').'/'.$slug.$fragment.')';
        }, $md);
    }

    // Best-effort heading slug to match ID attributes; enable heading IDs in renderer for 1:1
    private function slugFragment(string $text): string
    {
        $t = strtolower($text);
        // replace spaces/underscores with dashes
        $t = preg_replace('/[ _]+/u', '-', $t);
        // remove anything not letter/number/dash
        $t = preg_replace('/[^a-z0-9\-]/u', '', $t);
        // collapse dashes
        $t = preg_replace('/-+/u', '-', $t);
        return trim($t, '-');
    }
}
