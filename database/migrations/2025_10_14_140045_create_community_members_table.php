<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['member', 'moderator', 'admin'])->default('member');
            $table->boolean('is_approved')->default(false);
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Performance indexes
            $table->unique(['community_id', 'user_id']);
            $table->index(['community_id', 'is_approved']);
            $table->index(['community_id', 'role', 'is_approved']);
            $table->index(['user_id', 'is_approved']);
            $table->index(['user_id', 'joined_at']);
            $table->index(['is_approved', 'joined_at']);
            $table->index(['approved_by']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_members');
    }
};
