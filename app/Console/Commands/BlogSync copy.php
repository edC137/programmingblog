<?php

// namespace App\Console\Commands;

use App\Models\Tag;
use App\Models\Post;
use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\TechCategory;
use App\Services\ImagePipeline;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use League\CommonMark\ConverterInterface;

class BlogSync extends Command
{
    protected $signature = 'blog:sync {--dry} {--only=}';
    protected $description = 'Sync markdown posts from storage/app/posts into DB (with images)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry');
        $only = $this->option('only');
        $disk = Storage::disk('posts');

        $files = $this->listMarkdown($disk, $only);
        $converter = $this->makeCommonMark();
        $img = new ImagePipeline(postsDisk: 'posts', publicDisk: 'images_public');

        $errorCount = 0;

        foreach ($files as $path) {
            try {
                $mdRaw = $disk->get($path);
                $doc = $converter->convert($mdRaw);
                $front = $doc->getDocument()->data->get('front_matter') ?? [];
                if (is_string($front)) $front = \Symfony\Component\Yaml\Yaml::parse($front) ?? [];
                $front = is_array($front) ? $front : [];

                $markdown = $doc->getContent();

                // --- Cover handling (create webp + thumb) ---
                $coverUrl = $coverThumbUrl = null;
                $coverRel = null;

                if (!empty($front['cover_image'])) {
                    [$coverUrl, $coverThumbUrl, $coverRelMain, $coverRelThumb] =
                        $img->processCover($front['cover_image']);
                    $coverRel = $coverRelMain;
                }

                // --- Inline images rewrite + convert ---
                [$markdownProcessed] = $img->rewriteAndProcessInlineImages($markdown);

                // Render final HTML
                $html = (string) $converter->convert($markdownProcessed);

                $category = $this->upsertCategoryByName($front['category'] ?? 'Uncategorized');

                // Upsert post (like before) …
                // include cover/public URLs
               $payload = [
    'title'        => $front['title'] ?? pathinfo($path, PATHINFO_FILENAME),
    'slug'         => Str::slug($front['slug'] ?? pathinfo($path, PATHINFO_FILENAME)),
    'category_id'  => $category->id,
    'excerpt'      => $front['excerpt'] ?? null,
    'content_md'   => $markdownProcessed,
    'content_html' => $html,
    'published_at' => $front['published_at'] ?? null,
    'reading_time' => $this->estimateReadingTime($markdownProcessed),
    'difficulty'   => $front['difficulty'] ?? null,
    'cover_image'  => $coverUrl,     // public webp URL
    'source_path'  => 'posts://'.$path,
    'source_sha'   => sha1($mdRaw),
];

DB::transaction(function () use (&$post, $payload, $front) {
    // Find existing by unique source_path
    $existing = Post::where('source_path', $payload['source_path'])->first();

    // Ensure slug uniqueness (allow keeping same slug on self-update)
    $payload['slug'] = $this->uniqueSlug($payload['slug'], $existing?->id);

    if ($existing) {
        $existing->fill($payload)->save();
        $post = $existing;
    } else {
        $post = Post::create($payload);
    }

    // Tags
    $tagIds = $this->ensureTagIds($front['tags'] ?? []);
    $post->tags()->sync($tagIds);

    // Tech Categories
    $techIds = $this->ensureTechCategoryIds($front['tech_categories'] ?? []);
    $post->techCategories()->sync($techIds);
});

                if ($dry) {
                    $this->warn("~ DRY would upsert {$path}");
                } else {
                    // … your existing Post::updateOrCreate + tag/tech sync
                }

                $this->info("+ Synced {$path}");
            } catch (\Throwable $e) {
                $errorCount++;
                $this->error("! {$path}: ".$e->getMessage());
            }
        }

        if ($errorCount > 0) {
            $this->error("Completed with {$errorCount} error(s).");
            return 1; // fail correctly
        }

        $this->line('Done.'); 
        return 0;
    }

    private function makeCommonMark(): \League\CommonMark\MarkdownConverter
    {
        $env = new \League\CommonMark\Environment\Environment([]);
        $env->addExtension(new \League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension());
        $env->addExtension(new \League\CommonMark\Extension\FrontMatter\FrontMatterExtension());
        return new \League\CommonMark\MarkdownConverter($env);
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

    private function upsertCategoryByName(?string $name): Category
{
    $name = $name ?: 'Uncategorized';
    $slug = Str::slug($name);

    // Create by slug; update name if it changed (keeps unique name/slug constraints happy)
    $cat = Category::firstOrCreate(['slug' => $slug], ['name' => $name]);
    if ($cat->name !== $name) {
        $cat->name = $name;
        $cat->save();
    }
    return $cat;
}

private function ensureTagIds(array $names): array
{
    return collect($names)
        ->filter(fn($n) => filled($n))
        ->map(function ($n) {
            $slug = Str::slug($n);
            $tag = Tag::firstOrCreate(['slug' => $slug], ['name' => $n]);
            // keep display name fresh if changed
            if ($tag->name !== $n) { $tag->name = $n; $tag->save(); }
            return $tag->id;
        })
        ->values()
        ->all();
}

private function ensureTechCategoryIds(array $names): array
{
    return collect($names)
        ->filter(fn($n) => filled($n))
        ->map(function ($n) {
            $slug = Str::slug($n);
            $tech = TechCategory::firstOrCreate(['slug' => $slug], ['name' => $n]);
            if ($tech->name !== $n) { $tech->name = $n; $tech->save(); }
            return $tech->id;
        })
        ->values()
        ->all();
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
}
