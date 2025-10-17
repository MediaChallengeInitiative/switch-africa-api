<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Content>
 */
class ContentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = $this->faker->sentence(6);

        return [
            'title' => $title,
            'slug' => \Illuminate\Support\Str::slug($title) . '-' . $this->faker->unique()->numberBetween(1000, 9999),
            'body' => $this->faker->paragraphs(5, true),
            'excerpt' => $this->faker->text(200),
            'type' => $this->faker->randomElement(['article', 'news', 'opinion', 'interview', 'video', 'podcast', 'photo']),
            'status' => $this->faker->randomElement(['draft', 'pending', 'published', 'archived']),
            'is_featured' => $this->faker->boolean(20), // 20% chance of being featured
            'is_premium' => $this->faker->boolean(10), // 10% chance of being premium
            'view_count' => $this->faker->numberBetween(0, 10000),
            'like_count' => $this->faker->numberBetween(0, 1000),
            'share_count' => $this->faker->numberBetween(0, 500),
            'comment_count' => $this->faker->numberBetween(0, 200),
            'user_id' => \App\Models\User::factory(),
            'community_id' => $this->faker->boolean(70) ? \App\Models\Community::factory() : null,
            'tags' => $this->faker->randomElements(['technology', 'africa', 'innovation', 'startup', 'business', 'education', 'health', 'environment'], $this->faker->numberBetween(1, 4)),
            'metadata' => [
                'reading_time' => $this->faker->numberBetween(2, 15),
                'word_count' => $this->faker->numberBetween(300, 2000),
                'language' => $this->faker->randomElement(['en', 'fr', 'sw', 'ha', 'yo', 'ig']),
                'seo_keywords' => $this->faker->words(5)
            ],
            'featured_image_url' => $this->faker->boolean(60) ? $this->faker->imageUrl(800, 400, 'technology') : null,
            'source_url' => $this->faker->boolean(30) ? $this->faker->url : null,
            'published_at' => $this->faker->boolean(80) ? $this->faker->dateTimeBetween('-1 year', 'now') : null,
            'created_at' => $this->faker->dateTimeBetween('-1 year', 'now'),
            'updated_at' => function (array $attributes) {
                return $this->faker->dateTimeBetween($attributes['created_at'], 'now');
            }
        ];
    }
}
