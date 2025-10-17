<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('display_name')->nullable();
            $table->text('bio')->nullable();
            $table->string('location')->nullable();
            $table->string('website')->nullable();
            $table->string('avatar_url')->nullable();
            $table->json('social_links')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('preferred_language', 5)->default('en');
            $table->enum('role', ['user', 'moderator', 'admin'])->default('user');
            $table->json('notification_preferences')->nullable();
            $table->json('skills')->nullable();
            $table->string('occupation')->nullable();
            $table->string('education')->nullable();
            $table->string('company')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            // Performance indexes
            $table->unique('user_id');
            $table->index(['role', 'is_verified']);
            $table->index(['is_public', 'is_verified']);
            $table->index(['location']);
            $table->index(['occupation']);
            $table->index(['preferred_language']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
