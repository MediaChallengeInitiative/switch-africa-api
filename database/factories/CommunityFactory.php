<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Community>
 */
class CommunityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->words(3, true) . ' Community';

        return [
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name) . '-' . $this->faker->unique()->numberBetween(100, 999),
            'description' => $this->faker->paragraphs(3, true),
            'type' => $this->faker->randomElement(['general', 'tech', 'business', 'health', 'education', 'entertainment', 'sports', 'politics']),
            'is_public' => $this->faker->boolean(80), // 80% chance of being public
            'is_verified' => $this->faker->boolean(30), // 30% chance of being verified
            'members_count' => $this->faker->numberBetween(5, 50000),
            'content_count' => $this->faker->numberBetween(0, 1000),
            'admin_id' => \App\Models\User::factory(),
            'tags' => $this->faker->randomElements(['technology', 'community', 'africa', 'startup', 'networking', 'education', 'business'], $this->faker->numberBetween(1, 3)),
            'rules' => [
                'Be respectful to all members',
                'No spam or self-promotion without permission',
                'Stay on topic',
                'Follow community guidelines'
            ],
            'banner_image_url' => $this->faker->boolean(50) ? $this->faker->imageUrl(1200, 300, 'business') : null,
            'avatar_image_url' => $this->faker->boolean(70) ? $this->faker->imageUrl(200, 200, 'abstract') : null,
            'settings' => [
                'allow_member_posts' => $this->faker->boolean(90),
                'require_approval' => $this->faker->boolean(40),
                'allow_external_links' => $this->faker->boolean(70),
                'enable_discussions' => $this->faker->boolean(95)
            ],
            'created_at' => $this->faker->dateTimeBetween('-2 years', 'now'),
            'updated_at' => function (array $attributes) {
                return $this->faker->dateTimeBetween($attributes['created_at'], 'now');
            }
        ];
    }
}
