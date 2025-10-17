<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->longText('body')->nullable();
            $table->text('excerpt')->nullable();
            $table->enum('type', ['article', 'news', 'opinion', 'interview', 'video', 'podcast', 'photo'])->default('article');
            $table->enum('status', ['draft', 'pending', 'published', 'archived', 'rejected'])->default('draft');
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_premium')->default(false);
            $table->integer('view_count')->default(0);
            $table->integer('like_count')->default(0);
            $table->integer('share_count')->default(0);
            $table->integer('comment_count')->default(0);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('community_id')->nullable()->constrained()->nullOnDelete();
            $table->json('tags')->nullable();
            $table->json('metadata')->nullable();
            $table->string('featured_image_url')->nullable();
            $table->string('source_url')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Performance indexes
            $table->index(['status', 'published_at', 'deleted_at']);
            $table->index(['type', 'status', 'published_at']);
            $table->index(['user_id', 'status', 'deleted_at']);
            $table->index(['community_id', 'status', 'deleted_at']);
            $table->index(['is_featured', 'status', 'published_at']);
            $table->index(['is_premium', 'status']);
            $table->index(['slug', 'deleted_at']);
            $table->index(['view_count', 'status']);
            $table->index(['like_count', 'status']);
            $table->index(['published_at', 'status']);
            $table->index(['created_at', 'status']);

            // Full-text search index (MySQL only - commented for SQLite compatibility)
            // $table->fullText(['title', 'excerpt']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content');
    }
};