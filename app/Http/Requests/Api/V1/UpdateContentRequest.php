<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Update Content Request - Optimized for High Performance
 *
 * Handles content updates with comprehensive validation and media support
 */
class UpdateContentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'title' => [
                'sometimes',
                'string',
                'min:5',
                'max:255',
            ],
            'body' => [
                'sometimes',
                'string',
                'min:50',
                'max:50000',
            ],
            'excerpt' => [
                'nullable',
                'string',
                'max:500',
            ],
            'type' => [
                'sometimes',
                'string',
                'in:article,news,opinion,interview,video,podcast,photo',
            ],
            'status' => [
                'sometimes',
                'string',
                'in:draft,published,scheduled',
            ],
            'is_featured' => [
                'sometimes',
                'boolean',
            ],
            'is_premium' => [
                'sometimes',
                'boolean',
            ],
            'community_id' => [
                'nullable',
                'integer',
                'exists:communities,id',
            ],
            'tags' => [
                'sometimes',
                'array',
                'max:10',
            ],
            'tags.*' => [
                'string',
                'max:50',
                'distinct',
                'regex:/^[\pL\s\-]+$/u',
            ],
            'featured_image_url' => [
                'nullable',
                'url',
                'max:500',
            ],
            'source_url' => [
                'nullable',
                'url',
                'max:500',
            ],
            'metadata' => [
                'sometimes',
                'array',
            ],
            'metadata.author_note' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'metadata.reading_time' => [
                'nullable',
                'integer',
                'min:1',
                'max:300',
            ],
            'metadata.language' => [
                'nullable',
                'string',
                'size:2',
                'in:en,fr,ar,sw,pt,es,am,ha,yo,ig,zu,af',
            ],
            'metadata.location' => [
                'nullable',
                'string',
                'max:255',
            ],
            'metadata.external_id' => [
                'nullable',
                'string',
                'max:255',
            ],
            'published_at' => [
                'nullable',
                'date',
                'after:now',
            ],
            'media_files' => [
                'sometimes',
                'array',
                'max:10',
            ],
            'media_files.*.file' => [
                'file',
                'max:50240', // 50MB
                'mimes:jpg,jpeg,png,gif,webp,mp4,avi,mov,pdf,doc,docx',
            ],
            'media_files.*.title' => [
                'nullable',
                'string',
                'max:255',
            ],
            'media_files.*.alt_text' => [
                'nullable',
                'string',
                'max:255',
            ],
            'media_files.*.caption' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'title.min' => 'Title must be at least 5 characters long.',
            'title.max' => 'Title cannot exceed 255 characters.',
            'body.min' => 'Content body must be at least 50 characters long.',
            'body.max' => 'Content body cannot exceed 50,000 characters.',
            'type.in' => 'Invalid content type selected.',
            'status.in' => 'Invalid content status selected.',
            'excerpt.max' => 'Excerpt cannot exceed 500 characters.',
            'community_id.exists' => 'Selected community does not exist.',
            'tags.max' => 'You can only add up to 10 tags.',
            'tags.*.distinct' => 'Tags must be unique.',
            'tags.*.regex' => 'Tags may only contain letters, spaces, and hyphens.',
            'featured_image_url.url' => 'Please provide a valid image URL.',
            'source_url.url' => 'Please provide a valid source URL.',
            'metadata.reading_time.min' => 'Reading time must be at least 1 minute.',
            'metadata.reading_time.max' => 'Reading time cannot exceed 300 minutes.',
            'metadata.language.in' => 'Please select a supported language.',
            'published_at.after' => 'Scheduled publication date must be in the future.',
            'media_files.max' => 'You can upload up to 10 media files.',
            'media_files.*.file.max' => 'Each media file cannot exceed 50MB.',
            'media_files.*.file.mimes' => 'Invalid file type. Supported types: images, videos, documents.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $data = [];

        if ($this->has('title')) {
            $data['title'] = trim($this->title);
        }

        if ($this->has('body')) {
            $data['body'] = trim($this->body);
        }

        if ($this->has('excerpt')) {
            $data['excerpt'] = trim($this->excerpt) ?: null;
        }

        if ($this->has('tags') && is_array($this->tags)) {
            $data['tags'] = array_values(array_filter(
                array_map('trim', $this->tags),
                fn($tag) => !empty($tag)
            ));
        }

        // Auto-generate excerpt if body changed and excerpt not provided
        if ($this->has('body') && !$this->has('excerpt')) {
            $cleanBody = strip_tags($data['body'] ?? $this->body);
            $data['excerpt'] = strlen($cleanBody) > 200
                ? substr($cleanBody, 0, 197) . '...'
                : $cleanBody;
        }

        // Auto-recalculate reading time if body changed
        if ($this->has('body') && !$this->has('metadata.reading_time')) {
            $wordCount = str_word_count(strip_tags($data['body'] ?? $this->body));
            $readingTime = max(1, round($wordCount / 200)); // Average 200 words per minute
            $data['metadata'] = array_merge($this->metadata ?? [], [
                'reading_time' => $readingTime,
            ]);
        }

        $this->merge($data);
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Validate that community membership exists if community_id is being changed
            if ($this->has('community_id') && $this->community_id) {
                $isMember = $this->user()
                    ->communities()
                    ->wherePivot('community_id', $this->community_id)
                    ->wherePivot('is_approved', true)
                    ->exists();

                if (!$isMember) {
                    $validator->errors()->add('community_id', 'You must be a member of this community to post content.');
                }
            }

            // Validate premium content permissions
            if ($this->has('is_premium') && $this->boolean('is_premium') && !$this->user()->canCreatePremiumContent()) {
                $validator->errors()->add('is_premium', 'You do not have permission to create premium content.');
            }

            // Validate featured content permissions
            if ($this->has('is_featured') && $this->boolean('is_featured') && !$this->user()->canFeatureContent()) {
                $validator->errors()->add('is_featured', 'You do not have permission to feature content.');
            }

            // Validate status change permissions
            if ($this->has('status') && $this->status === 'published' && !$this->user()->canPublishContent()) {
                $validator->errors()->add('status', 'You do not have permission to publish content.');
            }
        });
    }
}
