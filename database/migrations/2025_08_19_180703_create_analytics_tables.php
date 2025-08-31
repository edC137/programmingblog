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
      

//         Schema::create('post_views', function (Blueprint $t) {
//             $t->id();
//             $t->foreignId('post_id')->constrained()->cascadeOnDelete();
//             $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
//             $t->string('session_id', 64)->nullable();
//             $t->string('ip_hash', 64)->nullable();
//             $t->timestamp('viewed_at')->useCurrent();
//             $t->index(['post_id','viewed_at']);
//         });

// Schema::create('post_daily_metrics', function (Blueprint $t) {
//             $t->id();
//             $t->foreignId('post_id')->constrained()->cascadeOnDelete();
//             $t->date('date');
//             $t->unsignedInteger('views')->default(0);
//             $t->unsignedInteger('engaged_seconds')->default(0);
//             $t->unsignedInteger('likes')->default(0);
//             $t->unsignedInteger('bookmarks')->default(0);
//             $t->unsignedInteger('comments')->default(0);
//             $t->unique(['post_id','date']);
//         });

        Schema::create('post_view_events', function (Blueprint $t) {
            $t->id();

            // FK: which post was viewed
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();

            // Null for guests; present for signed-in users
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // Privacy-safe dedupe fingerprint (HMAC of: user_id OR (session_id|ip|ua|date) with rotating salt)
            // Used to avoid counting the same person repeatedly within a window (e.g., same day)
            $t->char('fingerprint', 64)->nullable()->index();

            // Optional: hashed IP (HMAC) for coarse geo/abuse defense; keep nullable to minimize PII
            $t->char('ip_hash', 64)->nullable();

            // Optional: seconds actively engaged on this hit (clamped, e.g., 0–600)
            $t->unsignedSmallInteger('engaged_seconds')->nullable();

            // When the view happened
            $t->timestamp('viewed_at')->useCurrent();

            // Common filters
            $t->index(['post_id', 'viewed_at']);
        });

        Schema::create('post_view_uniques', function (Blueprint $t) {
            $t->id();

            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->date('date');

            // The same fingerprint can only be counted once per (post, day)
            $t->char('fingerprint', 64);

            $t->timestamp('first_viewed_at')->useCurrent();

            // Uniqueness: prevents double-counting
            $t->unique(['post_id', 'date', 'fingerprint']);

            // Fast lookups for daily rollups
            $t->index(['post_id', 'date']);
        });

        Schema::create('post_daily_metrics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->date('date');

            // Totals for the day (BIGINT to be future-proof)
            $t->unsignedBigInteger('views')->default(0);           // total views (events)
            $t->unsignedBigInteger('unique_views')->default(0);    // distinct viewers from post_view_uniques
            $t->unsignedBigInteger('engaged_seconds')->default(0); // sum of engaged seconds
            $t->unsignedBigInteger('upvotes')->default(0);
            $t->unsignedBigInteger('downvotes')->default(0);
            $t->unsignedBigInteger('bookmarks')->default(0);
            $t->unsignedBigInteger('comments')->default(0);

            $t->unique(['post_id','date']);
            $t->index(['post_id','date']);
        });

       
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('post_views');
        Schema::dropIfExists('post_daily_metrics');
    }
};
