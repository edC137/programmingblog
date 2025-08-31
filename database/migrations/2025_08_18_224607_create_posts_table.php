<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            
            // Core
            $t->foreignId('author_id')->constrained('users')->cascadeOnDelete(); // add author
            $t->foreignId('category_id')->constrained()->cascadeOnUpdate()->nullOnDelete(); //if category is deleted will be set to null

            $t->string('title');
            $t->string('slug')->unique();
            $t->text('excerpt')->nullable();

            // Content (store only body HTML for serving; keep MD for editing if you need it)
            $t->longText('content_md')->nullable();     // optional if you edit in MD
            $t->longText('content_html');               // the rendered body only
            
            $t->boolean('is_published')->default(false)->index();
            $t->timestamp('published_at')->nullable()->index();

            // Presentation
            $t->string('cover_image')->nullable(); // public/CDN path
            $t->string('cover_thumb')->nullable(); // public/CDN path
            $t->unsignedSmallInteger('reading_time')->default(0);
            $t->enum('difficulty', ['beginner','intermediate','advanced'])->nullable();

            // Denormalized analytics (materialized totals)
            $t->unsignedBigInteger('views_count')->default(0);
            $t->unsignedBigInteger('upvotes_count')->default(0);
            $t->unsignedBigInteger('downvotes_count')->default(0);
            $t->bigInteger('score')->default(0); // up - down, signed
            $t->unsignedBigInteger('bookmarks_count')->default(0);
            $t->unsignedBigInteger('comments_count')->default(0);

            // Source tracking (if syncing from files)
            $t->string('source_path')->nullable()->unique(); // keep nullable if not all posts have a file
            $t->string('source_sha')->nullable();

            $t->timestamps();
            $t->softDeletes(); // nice to have
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
