<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ImagePipeline
{
    public function __construct(
        private string $postsDisk = 'posts',
        private string $publicDisk = 'images_public',
        private int $webpQuality = 82,
        private int $thumbMaxWidth = 800
    ) {}

    /** Convert cover image → .webp and make a thumbnail (thumb/*.webp). Returns [url_main, url_thumb, rel_main, rel_thumb]. */
    public function processCover(string $relFromImages): array
    {
        // normalize like "covers/hello.jpg" or with "images/…"
        $rel = $this->normalizeUnderImages($relFromImages);

        $mainOut = $this->toWebpRel($rel);                      // images/covers/hello.webp
        $thumbOut = 'images/thumb/'.pathinfo($rel, PATHINFO_FILENAME).'.webp';

        $this->ensureConvertedWebp($rel, $mainOut);
        $this->ensureThumbnailWebp($rel, $thumbOut);

        // Mirror to public for both
        $this->syncToPublic([$mainOut, $thumbOut]);

        return [
            $this->publicUrl($mainOut),
            $this->publicUrl($thumbOut),
            $mainOut,
            $thumbOut,
        ];
    }

    /** Rewrite markdown: Obsidian embeds + std. markdown images → point at .webp; convert all. Returns [markdown, rels[]] */
    public function rewriteAndProcessInlineImages(string $markdown): array
    {
        $rels = [];

        // Build a quick index of available source images once
        $index = $this->indexImages();

        // 1) Obsidian embeds: ![[path|alt/size]]
        $markdown = preg_replace_callback('/!\[\[([^\]]+)\]\]/', function ($m) use (&$rels, $index) {
            [$raw, $inner] = $m;
            [$path, $altOrSize] = array_pad(explode('|', $inner, 2), 2, null);
            $alt = $altOrSize && !preg_match('/^\d+(x\d+)?$/', $altOrSize) ? $altOrSize : pathinfo($path, PATHINFO_FILENAME);

            $srcRel = $this->resolveObsidianPath($path, $index); // images/…/file.ext
            if (!$srcRel) {
                throw new RuntimeException("Obsidian image not found: {$path}");
            }

            $outRel = $this->toWebpRel($srcRel);
            $this->ensureConvertedWebp($srcRel, $outRel);
            $rels[] = $outRel;

            // Markdown image syntax → CommonMark will render <img>
            return '!['.($alt ?: '').']('.$this->publicUrl($outRel).')';
        }, $markdown);

        // 2) Standard Markdown images: ![alt](path)
        $markdown = preg_replace_callback('/!\[([^\]]*)\]\(([^)]+)\)/', function ($m) use (&$rels, $index) {
            [, $alt, $path] = $m;
            $path = trim($path, " \t\n\r\"'");

            // If already absolute http(s), leave it alone
            if (preg_match('#^https?://#i', $path)) {
                return $m[0];
            }

            // Normalize/resolve relative
            $srcRel = $this->normalizeUnderImages($path);
            if (!Storage::disk($this->postsDisk)->exists($srcRel)) {
                // try resolve by basename from index
                $res = $this->resolveObsidianPath($path, $index);
                if (!$res) throw new RuntimeException("Markdown image not found: {$path}");
                $srcRel = $res;
            }

            // SVG/GIF are not converted; others → webp
            $ext = strtolower(pathinfo($srcRel, PATHINFO_EXTENSION));
            $outRel = in_array($ext, ['svg','gif']) ? $srcRel : $this->toWebpRel($srcRel);
            $this->ensureConvertedWebp($srcRel, $outRel);
            $rels[] = $outRel;

            return '!['.$alt.']('.$this->publicUrl($outRel).')';
        }, $markdown);

        // De-dupe and mirror to public
        $rels = array_values(array_unique($rels));
        $this->syncToPublic($rels);

        return [$markdown, $rels];
    }

    /** ---- helpers ---- */

    private function publicUrl(string $rel): string
    {
        // rel like "images/foo.webp"
      // For a disk rooted at public_path('blog_images'),
    // the public URL is APP_URL.'/blog_images/'.$rel
    return rtrim(config('app.url'), '/').'/blog_images/'.ltrim($rel, '/');
    }

    private function normalizeUnderImages(string $p): string
    {
        $p = ltrim($p, '/');
        return Str::startsWith($p, 'images/') ? $p : 'images/'.$p;
    }

    private function toWebpRel(string $rel): string
    {
        $noExt = preg_replace('/\.[^.]+$/', '', $rel);
        return $noExt.'.webp';
    }

    /** Build a [basename => relpath] map for quick Obsidian resolves. */
    private function indexImages(): array
    {
        $disk = Storage::disk($this->postsDisk);
        $files = collect($disk->allFiles('images'))
            ->filter(fn($p) => preg_match('/\.(png|jpe?g|webp|gif|svg)$/i', $p))
            ->values();
        $map = [];
        foreach ($files as $f) {
            $base = strtolower(pathinfo($f, PATHINFO_BASENAME));
            $map[$base] = $f;
        }
        return $map;
    }

    /** Resolve Obsidian reference like "myimg.png" or "dir/myimg.png" using index. */
    private function resolveObsidianPath(string $ref, array $index): ?string
    {
        $ref = trim($ref);
        $refBase = strtolower(pathinfo($ref, PATHINFO_BASENAME));
        if (isset($index[$refBase])) return $index[$refBase];

        // Also try without extension
        $name = strtolower(pathinfo($refBase, PATHINFO_FILENAME));
        foreach (['png','jpg','jpeg','webp','gif','svg'] as $ext) {
            $key = "{$name}.{$ext}";
            if (isset($index[$key])) return $index[$key];
        }
        return null;
    }

    /** Convert src (images/*.png|jpg|jpeg) → outRel (.webp). Pass-through svg/gif/webp. */
    private function ensureConvertedWebp(string $srcRel, string $outRel): void
    {
        $disk = Storage::disk($this->postsDisk);
        if (!$disk->exists($srcRel)) {
            throw new RuntimeException("Source image missing: {$srcRel}");
        }

        $srcAbs = $disk->path($srcRel);
        $outAbs = $disk->path($outRel);

        $srcExt = strtolower(pathinfo($srcRel, PATHINFO_EXTENSION));
        if (in_array($srcExt, ['svg','gif','webp'])) {
            // Copy (or skip if up-to-date)
            if (!$this->upToDate($srcAbs, $outAbs)) {
                $this->ensureDir(dirname($outAbs));
                copy($srcAbs, $outAbs);
            }
            return;
        }

        // Only convert if needed
        if ($this->upToDate($srcAbs, $outAbs)) return;

        if (!function_exists('imagewebp')) {
            throw new RuntimeException('PHP GD WebP support is not enabled.');
        }

        $this->ensureDir(dirname($outAbs));

        // Decode
        if ($srcExt === 'png') {
            $im = @imagecreatefrompng($srcAbs);
            if (!$im) throw new RuntimeException("PNG decode failed: {$srcRel}");
            // preserve alpha
            imagepalettetotruecolor($im);
            imagealphablending($im, true);
            imagesavealpha($im, true);
        } elseif (in_array($srcExt, ['jpg','jpeg'])) {
            $im = @imagecreatefromjpeg($srcAbs);
            if (!$im) throw new RuntimeException("JPEG decode failed: {$srcRel}");
        } else {
            throw new RuntimeException("Unsupported extension for conversion: {$srcExt}");
        }

        // Encode to webp
        if (!@imagewebp($im, $outAbs, $this->webpQuality)) {
            imagedestroy($im);
            throw new RuntimeException("WebP encode failed: {$outRel}");
        }
        imagedestroy($im);
        @touch($outAbs, filemtime($srcAbs)); // keep mtime
    }

    /** Make a resized thumbnail at thumb/*.webp (max width). */
    private function ensureThumbnailWebp(string $srcRel, string $thumbRel): void
    {
        $disk = Storage::disk($this->postsDisk);
        $srcAbs = $disk->path($srcRel);
        $thumbAbs = $disk->path($thumbRel);

        if ($this->upToDate($srcAbs, $thumbAbs)) return;

        if (!function_exists('imagewebp')) {
            throw new RuntimeException('PHP GD WebP support is not enabled.');
        }

        $ext = strtolower(pathinfo($srcRel, PATHINFO_EXTENSION));
        if ($ext === 'svg' || $ext === 'gif') {
            // No raster resize: copy as-is to thumb (same file)
            $this->ensureDir(dirname($thumbAbs));
            copy($srcAbs, $thumbAbs);
            return;
        }

        // load
        $src = in_array($ext, ['jpg','jpeg'])
            ? @imagecreatefromjpeg($srcAbs)
            : @imagecreatefrompng($srcAbs);

        if (!$src) throw new RuntimeException("Thumb decode failed: {$srcRel}");

        $w = imagesx($src); $h = imagesy($src);
        $maxW = $this->thumbMaxWidth;
        if ($w <= $maxW) {
            // just encode smaller file
            $this->ensureDir(dirname($thumbAbs));
            if (!@imagewebp($src, $thumbAbs, $this->webpQuality)) {
                imagedestroy($src);
                throw new RuntimeException("Thumb encode failed: {$thumbRel}");
            }
            imagedestroy($src);
            @touch($thumbAbs, filemtime($srcAbs));
            return;
        }

        $scale = $maxW / $w;
        $nw = $maxW;
        $nh = (int) round($h * $scale);
        $dst = imagecreatetruecolor($nw, $nh);

        // preserve alpha for png
        if ($ext === 'png') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $this->ensureDir(dirname($thumbAbs));
        if (!@imagewebp($dst, $thumbAbs, $this->webpQuality)) {
            imagedestroy($dst);
            imagedestroy($src);
            throw new RuntimeException("Thumb encode failed: {$thumbRel}");
        }
        imagedestroy($dst);
        imagedestroy($src);
        @touch($thumbAbs, filemtime($srcAbs));
    }

    /** Mirror specific relative paths (under images/) from posts disk → public disk, keeping same subtree. */
    public function syncToPublic(array $relPaths): void
    {
        $posts = Storage::disk($this->postsDisk);
        $pub = Storage::disk($this->publicDisk);

        foreach ($relPaths as $rel) {
            if (!$posts->exists($rel)) {
                throw new RuntimeException("Sync source missing: {$rel}");
            }
            $dir = Str::beforeLast($rel, '/');
            if ($dir && !$pub->exists($dir)) {
                $pub->makeDirectory($dir);
            }
            $pub->put($rel, $posts->get($rel), 'public');
        }
    }

    private function ensureDir(string $absDir): void
    {
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0775, true);
        }
    }

    private function upToDate(string $srcAbs, string $dstAbs): bool
    {
        return file_exists($dstAbs) && @filemtime($dstAbs) >= @filemtime($srcAbs);
    }
}
