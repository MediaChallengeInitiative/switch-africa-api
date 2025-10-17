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
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('filename');
            $table->string('url');
            $table->string('disk')->default('public');
            $table->string('mime_type', 100);
            $table->enum('type', ['image', 'video', 'audio', 'document', 'other'])->default('image');
            $table->integer('size'); // Size in bytes
            $table->json('metadata')->nullable(); // Width, height, duration, etc.
            $table->integer('order')->default(0);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            // Performance indexes
            $table->index(['content_id', 'type', 'order']);
            $table->index(['user_id', 'type']);
            $table->index(['type', 'created_at']);
            $table->index(['mime_type']);
            $table->index(['size']);
            $table->index(['created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};