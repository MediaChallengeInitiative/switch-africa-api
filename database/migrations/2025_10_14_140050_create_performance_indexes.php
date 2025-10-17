<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add additional performance indexes
        Schema::table('users', function (Blueprint $table) {
            $table->index(['email_verified_at', 'is_active']);
            $table->index(['timezone']);
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->index(['display_name']);
            $table->index(['date_of_birth']);
        });

        Schema::table('communities', function (Blueprint $table) {
            $table->index(['name']);
            // $table->fullText(['name', 'description']); // MySQL only - commented for SQLite
        });

        Schema::table('content', function (Blueprint $table) {
            $table->index(['featured_image_url']);
            $table->index(['source_url']);
        });

        // Create composite indexes for common query patterns
        DB::statement('CREATE INDEX idx_content_trending ON content (view_count DESC, like_count DESC, published_at DESC) WHERE status = "published" AND deleted_at IS NULL');

        DB::statement('CREATE INDEX idx_content_recent_by_community ON content (community_id, published_at DESC) WHERE status = "published" AND deleted_at IS NULL');

        DB::statement('CREATE INDEX idx_users_active_by_country ON users (country_code, last_active_at DESC) WHERE is_active = true AND deleted_at IS NULL');

        DB::statement('CREATE INDEX idx_communities_popular ON communities (members_count DESC, content_count DESC) WHERE is_public = true AND deleted_at IS NULL');

        // Create indexes for JSON columns (MySQL 8.0+)
        try {
            DB::statement('CREATE INDEX idx_profiles_skills ON profiles ((CAST(skills AS JSON)))');
            DB::statement('CREATE INDEX idx_content_tags ON content ((CAST(tags AS JSON)))');
            DB::statement('CREATE INDEX idx_communities_tags ON communities ((CAST(tags AS JSON)))');
        } catch (Exception $e) {
            // Ignore if MySQL version doesn't support JSON indexes
            // or if the syntax is not supported
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop custom indexes
        try {
            DB::statement('DROP INDEX idx_content_trending ON content');
            DB::statement('DROP INDEX idx_content_recent_by_community ON content');
            DB::statement('DROP INDEX idx_users_active_by_country ON users');
            DB::statement('DROP INDEX idx_communities_popular ON communities');
            DB::statement('DROP INDEX idx_profiles_skills ON profiles');
            DB::statement('DROP INDEX idx_content_tags ON content');
            DB::statement('DROP INDEX idx_communities_tags ON communities');
        } catch (Exception $e) {
            // Ignore errors during drop
        }

        // Drop standard indexes
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['email_verified_at', 'is_active']);
            $table->dropIndex(['timezone']);
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropIndex(['display_name']);
            $table->dropIndex(['date_of_birth']);
        });

        Schema::table('communities', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->dropFullText(['name', 'description']);
        });

        Schema::table('content', function (Blueprint $table) {
            $table->dropIndex(['featured_image_url']);
            $table->dropIndex(['source_url']);
        });
    }
};