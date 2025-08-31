<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Schema::create('post_likes', function (Blueprint $t) {
        //     $t->id();
        //     $t->foreignId('post_id')->constrained()->cascadeOnDelete();
        //     $t->foreignId('user_id')->constrained()->cascadeOnDelete();
        //     $t->timestamps();
        //     $t->unique(['post_id','user_id']);
        // });

        // Schema::create('post_bookmarks', function (Blueprint $t) {
        //     $t->id();
        //     $t->foreignId('post_id')->constrained()->cascadeOnDelete();
        //     $t->foreignId('user_id')->constrained()->cascadeOnDelete();
        //     $t->timestamps();
        //     $t->unique(['post_id','user_id']);
        // });

         Schema::create('post_votes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();

            // +1 for upvote, -1 for downvote
            $t->tinyInteger('vote'); // store only -1 or +1

            $t->timestamps();

            // Each user can only have one vote per post; update toggles/upserts this row
            $t->unique(['post_id','user_id']);

            // If your DB supports it, enforce allowed values
            if (Schema::hasTable('post_votes')) {
                DB::statement("ALTER TABLE post_votes ADD CONSTRAINT chk_vote CHECK (vote IN (-1, 1))");
            }
        });

        Schema::create('post_bookmarks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();

            // You typically only need created_at; updated_at is rarely useful here
            $t->timestamp('created_at')->useCurrent();

            $t->unique(['post_id','user_id']);
            $t->index(['user_id','created_at']); // quick "my bookmarks" listing
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('post_likes');
         Schema::dropIfExists('post_bookmarks');
    }
};
