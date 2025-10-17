<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Models\Content;
use App\Models\Community;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ContentManagementTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    private string $apiPrefix = '/api/v1';
    private User $user;
    private string $authToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->authToken = $this->user->createToken('API Test Token')->plainTextToken;
    }

    private function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->authToken,
            'Accept' => 'application/json'
        ];
    }

    /**
     * Test user can create content successfully
     */
    public function test_user_can_create_content(): void
    {
        $community = Community::factory()->create();

        $contentData = [
            'title' => 'Test Article',
            'body' => 'This is a comprehensive test article about technology in Africa.',
            'type' => 'article',
            'community_id' => $community->id,
            'tags' => ['technology', 'africa', 'innovation'],
            'is_featured' => false,
            'is_premium' => false
        ];

        $response = $this->withHeaders($this->authHeaders())
                        ->postJson($this->apiPrefix . '/content', $contentData);

        $response->assertStatus(201)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'title',
                        'slug',
                        'body',
                        'type',
                        'status',
                        'community_id',
                        'user_id',
                        'tags',
                        'view_count',
                        'like_count',
                        'created_at'
                    ]
                ]);

        $this->assertDatabaseHas('content', [
            'title' => $contentData['title'],
            'user_id' => $this->user->id,
            'community_id' => $community->id,
            'status' => 'draft'
        ]);
    }

    /**
     * Test content creation validation
     */
    public function test_content_creation_validation(): void
    {
        $contentData = [
            'title' => '',
            'body' => '',
            'type' => 'invalid_type',
            'community_id' => 999999
        ];

        $response = $this->withHeaders($this->authHeaders())
                        ->postJson($this->apiPrefix . '/content', $contentData);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['title', 'body', 'type']);
    }

    /**
     * Test user can retrieve their content
     */
    public function test_user_can_retrieve_own_content(): void
    {
        $content = Content::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'published'
        ]);

        $response = $this->withHeaders($this->authHeaders())
                        ->getJson($this->apiPrefix . '/content/' . $content->id);

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'id',
                        'title',
                        'body',
                        'author',
                        'community',
                        'tags',
                        'engagement_metrics'
                    ]
                ]);
    }

    /**
     * Test user can update their content
     */
    public function test_user_can_update_own_content(): void
    {
        $content = Content::factory()->create([
            'user_id' => $this->user->id
        ]);

        $updateData = [
            'title' => 'Updated Article Title',
            'body' => 'Updated article content with new information.',
            'tags' => ['updated', 'technology', 'africa']
        ];

        $response = $this->withHeaders($this->authHeaders())
                        ->putJson($this->apiPrefix . '/content/' . $content->id, $updateData);

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'message',
                    'data' => [
                        'id',
                        'title',
                        'body',
                        'tags'
                    ]
                ]);

        $this->assertDatabaseHas('content', [
            'id' => $content->id,
            'title' => $updateData['title'],
            'body' => $updateData['body']
        ]);
    }

    /**
     * Test user cannot update other users' content
     */
    public function test_user_cannot_update_others_content(): void
    {
        $otherUser = User::factory()->create();
        $content = Content::factory()->create([
            'user_id' => $otherUser->id
        ]);

        $updateData = [
            'title' => 'Unauthorized Update'
        ];

        $response = $this->withHeaders($this->authHeaders())
                        ->putJson($this->apiPrefix . '/content/' . $content->id, $updateData);

        $response->assertStatus(403);
    }

    /**
     * Test user can delete their content
     */
    public function test_user_can_delete_own_content(): void
    {
        $content = Content::factory()->create([
            'user_id' => $this->user->id
        ]);

        $response = $this->withHeaders($this->authHeaders())
                        ->deleteJson($this->apiPrefix . '/content/' . $content->id);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Content deleted successfully'
                ]);

        $this->assertSoftDeleted('content', [
            'id' => $content->id
        ]);
    }

    /**
     * Test content listing with pagination
     */
    public function test_content_listing_with_pagination(): void
    {
        Content::factory()->count(15)->create([
            'status' => 'published'
        ]);

        $response = $this->withHeaders($this->authHeaders())
                        ->getJson($this->apiPrefix . '/content?page=1&per_page=10');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'content' => [
                            '*' => [
                                'id',
                                'title',
                                'excerpt',
                                'author',
                                'community',
                                'published_at'
                            ]
                        ],
                        'pagination' => [
                            'current_page',
                            'total_pages',
                            'per_page',
                            'total_items'
                        ]
                    ]
                ]);
    }

    /**
     * Test content filtering by type
     */
    public function test_content_filtering_by_type(): void
    {
        Content::factory()->create([
            'type' => 'article',
            'status' => 'published'
        ]);

        Content::factory()->create([
            'type' => 'video',
            'status' => 'published'
        ]);

        $response = $this->withHeaders($this->authHeaders())
                        ->getJson($this->apiPrefix . '/content?type=article');

        $response->assertStatus(200);

        $data = $response->json('data.content');
        foreach ($data as $content) {
            $this->assertEquals('article', $content['type']);
        }
    }

    /**
     * Test content search functionality
     */
    public function test_content_search(): void
    {
        Content::factory()->create([
            'title' => 'African Technology Innovation',
            'body' => 'This article discusses technology trends in Africa.',
            'status' => 'published'
        ]);

        Content::factory()->create([
            'title' => 'European Markets',
            'body' => 'Analysis of European financial markets.',
            'status' => 'published'
        ]);

        $response = $this->withHeaders($this->authHeaders())
                        ->getJson($this->apiPrefix . '/content?search=technology');

        $response->assertStatus(200);

        $data = $response->json('data.content');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Technology', $data[0]['title']);
    }

    /**
     * Test content engagement metrics
     */
    public function test_content_engagement_tracking(): void
    {
        $content = Content::factory()->create([
            'status' => 'published',
            'view_count' => 10,
            'like_count' => 5
        ]);

        $response = $this->withHeaders($this->authHeaders())
                        ->getJson($this->apiPrefix . '/content/' . $content->id);

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'engagement_metrics' => [
                            'views',
                            'likes',
                            'shares',
                            'comments'
                        ]
                    ]
                ]);
    }

    /**
     * Test featured content listing
     */
    public function test_featured_content_listing(): void
    {
        Content::factory()->create([
            'is_featured' => true,
            'status' => 'published'
        ]);

        Content::factory()->create([
            'is_featured' => false,
            'status' => 'published'
        ]);

        $response = $this->withHeaders($this->authHeaders())
                        ->getJson($this->apiPrefix . '/content/featured');

        $response->assertStatus(200);

        $data = $response->json('data.content');
        foreach ($data as $content) {
            $this->assertTrue($content['is_featured']);
        }
    }

    /**
     * Test content status transitions
     */
    public function test_content_status_transitions(): void
    {
        $content = Content::factory()->create([
            'user_id' => $this->user->id,
            'status' => 'draft'
        ]);

        // Publish content
        $response = $this->withHeaders($this->authHeaders())
                        ->patchJson($this->apiPrefix . '/content/' . $content->id . '/publish');

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Content published successfully'
                ]);

        $this->assertDatabaseHas('content', [
            'id' => $content->id,
            'status' => 'published'
        ]);
    }

    /**
     * Test community-specific content filtering
     */
    public function test_community_content_filtering(): void
    {
        $community = Community::factory()->create();

        Content::factory()->create([
            'community_id' => $community->id,
            'status' => 'published'
        ]);

        Content::factory()->create([
            'community_id' => null,
            'status' => 'published'
        ]);

        $response = $this->withHeaders($this->authHeaders())
                        ->getJson($this->apiPrefix . '/communities/' . $community->id . '/content');

        $response->assertStatus(200);

        $data = $response->json('data.content');
        foreach ($data as $content) {
            $this->assertEquals($community->id, $content['community_id']);
        }
    }
}
