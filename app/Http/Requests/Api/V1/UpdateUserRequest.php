<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Update User Request - Optimized for African Markets
 *
 * Handles user profile updates with comprehensive validation
 */
class UpdateUserRequest extends FormRequest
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
        $userId = $this->user()->id;

        return [
            'name' => [
                'sometimes',
                'string',
                'min:2',
                'max:255',
                'regex:/^[\pL\s\-\.]+$/u',
            ],
            'email' => [
                'sometimes',
                'string',
                'email:rfc,dns',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'phone' => [
                'nullable',
                'string',
                'regex:/^\+?[1-9]\d{1,14}$/',
                Rule::unique('users', 'phone')->ignore($userId),
            ],
            'timezone' => [
                'nullable',
                'string',
                'timezone',
            ],
            'language' => [
                'nullable',
                'string',
                'size:2',
                'in:en,fr,ar,sw,pt,es,am,ha,yo,ig,zu,af',
            ],

            // Profile fields
            'display_name' => [
                'nullable',
                'string',
                'min:2',
                'max:100',
                'regex:/^[\pL\s\-\.]+$/u',
            ],
            'bio' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'location' => [
                'nullable',
                'string',
                'max:255',
            ],
            'website' => [
                'nullable',
                'url',
                'max:255',
            ],
            'date_of_birth' => [
                'nullable',
                'date',
                'before:today',
                'after:1900-01-01',
            ],
            'gender' => [
                'nullable',
                'string',
                'in:male,female,other,prefer_not_to_say',
            ],
            'occupation' => [
                'nullable',
                'string',
                'max:255',
            ],
            'education' => [
                'nullable',
                'string',
                'in:primary,secondary,diploma,undergraduate,postgraduate,phd,other',
            ],
            'company' => [
                'nullable',
                'string',
                'max:255',
            ],
            'skills' => [
                'nullable',
                'array',
                'max:20',
            ],
            'skills.*' => [
                'string',
                'max:100',
                'distinct',
            ],
            'is_public' => [
                'nullable',
                'boolean',
            ],
            'social_links' => [
                'nullable',
                'array',
            ],
            'social_links.facebook' => [
                'nullable',
                'url',
                'max:255',
            ],
            'social_links.twitter' => [
                'nullable',
                'url',
                'max:255',
            ],
            'social_links.linkedin' => [
                'nullable',
                'url',
                'max:255',
            ],
            'social_links.instagram' => [
                'nullable',
                'url',
                'max:255',
            ],
            'notification_preferences' => [
                'nullable',
                'array',
            ],
            'notification_preferences.email_notifications' => [
                'nullable',
                'boolean',
            ],
            'notification_preferences.push_notifications' => [
                'nullable',
                'boolean',
            ],
            'notification_preferences.community_updates' => [
                'nullable',
                'boolean',
            ],
            'notification_preferences.content_recommendations' => [
                'nullable',
                'boolean',
            ],
            'notification_preferences.marketing_emails' => [
                'nullable',
                'boolean',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'Name may only contain letters, spaces, hyphens, and dots.',
            'email.email' => 'Please provide a valid email address.',
            'email.unique' => 'This email address is already taken.',
            'phone.regex' => 'Please provide a valid phone number with country code.',
            'phone.unique' => 'This phone number is already registered.',
            'display_name.regex' => 'Display name may only contain letters, spaces, hyphens, and dots.',
            'bio.max' => 'Bio cannot exceed 1000 characters.',
            'website.url' => 'Please provide a valid website URL.',
            'date_of_birth.before' => 'Date of birth must be in the past.',
            'date_of_birth.after' => 'Please provide a valid date of birth.',
            'skills.max' => 'You can only add up to 20 skills.',
            'skills.*.distinct' => 'Skills must be unique.',
            'language.in' => 'Please select a supported language.',
            'gender.in' => 'Please select a valid gender option.',
            'education.in' => 'Please select a valid education level.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $data = [];

        if ($this->has('email')) {
            $data['email'] = strtolower(trim($this->email));
        }

        if ($this->has('phone')) {
            $data['phone'] = $this->sanitizePhone($this->phone);
        }

        if ($this->has('name')) {
            $data['name'] = trim($this->name);
        }

        if ($this->has('display_name')) {
            $data['display_name'] = trim($this->display_name);
        }

        if ($this->has('language')) {
            $data['language'] = strtolower($this->language);
        }

        if ($this->has('bio')) {
            $data['bio'] = trim($this->bio);
        }

        if ($this->has('location')) {
            $data['location'] = trim($this->location);
        }

        if ($this->has('occupation')) {
            $data['occupation'] = trim($this->occupation);
        }

        if ($this->has('company')) {
            $data['company'] = trim($this->company);
        }

        if ($this->has('skills') && is_array($this->skills)) {
            $data['skills'] = array_values(array_filter(
                array_map('trim', $this->skills),
                fn($skill) => !empty($skill)
            ));
        }

        $this->merge($data);
    }

    /**
     * Sanitize phone number.
     */
    private function sanitizePhone(?string $phone): ?string
    {
        if (!$phone) {
            return null;
        }

        // Remove all non-digit characters except +
        $phone = preg_replace('/[^\d+]/', '', $phone);

        // Ensure it starts with + if it doesn't already
        if ($phone && !str_starts_with($phone, '+')) {
            $phone = '+' . $phone;
        }

        return $phone;
    }
}