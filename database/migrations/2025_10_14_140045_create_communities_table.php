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
        Schema::create('communities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('avatar_url')->nullable();
            $table->string('cover_url')->nullable();
            $table->boolean('is_public')->default(true);
            $table->boolean('requires_approval')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->json('rules')->nullable();
            $table->json('tags')->nullable();
            $table->string('category')->nullable();
            $table->integer('members_count')->default(0);
            $table->integer('content_count')->default(0);
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // Performance indexes
            $table->index(['slug', 'deleted_at']);
            $table->index(['is_public', 'deleted_at']);
            $table->index(['is_featured', 'is_public']);
            $table->index(['category', 'is_public']);
            $table->index(['created_by', 'deleted_at']);
            $table->index(['members_count', 'is_public']);
            $table->index(['last_activity_at', 'is_public']);
            $table->index(['created_at', 'is_public']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('communities');
    }
};
