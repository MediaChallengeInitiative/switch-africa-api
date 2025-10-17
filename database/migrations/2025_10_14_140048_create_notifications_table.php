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
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->enum('type', [
                'content_published',
                'content_liked',
                'content_commented',
                'community_joined',
                'community_approved',
                'community_role_changed',
                'user_followed',
                'payment_successful',
                'payment_failed',
                'system_announcement',
                'security_alert'
            ]);
            $table->string('title');
            $table->text('message');
            $table->json('data')->nullable();
            $table->string('action_url')->nullable();
            $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('related_model')->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('push_sent_at')->nullable();
            $table->timestamps();

            // Performance indexes
            $table->index(['user_id', 'read_at']);
            $table->index(['user_id', 'type', 'read_at']);
            $table->index(['user_id', 'priority', 'read_at']);
            $table->index(['type', 'created_at']);
            $table->index(['priority', 'email_sent_at']);
            $table->index(['priority', 'push_sent_at']);
            $table->index(['related_user_id']);
            $table->index(['related_model', 'related_id']);
            $table->index(['created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};