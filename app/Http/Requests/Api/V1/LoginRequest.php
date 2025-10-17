<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Login Request - Optimized for African Markets
 *
 * Handles authentication with email/phone support and rate limiting considerations
 */
class LoginRequest extends FormRequest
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
            'login' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) {
                    // Must be valid email or phone number
                    if (!filter_var($value, FILTER_VALIDATE_EMAIL) &&
                        !preg_match('/^\+?[1-9]\d{1,14}$/', $value)) {
                        $fail('The login field must be a valid email address or phone number.');
                    }
                },
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:255',
            ],
            'remember' => [
                'nullable',
                'boolean',
            ],
            'device_name' => [
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'login.required' => 'Email or phone number is required.',
            'login.max' => 'Email or phone number is too long.',
            'password.required' => 'Password is required.',
            'password.min' => 'Password must be at least 8 characters.',
            'device_name.max' => 'Device name is too long.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'login' => strtolower(trim($this->login ?? '')),
            'device_name' => trim($this->device_name ?? '') ?: $this->getUserAgent(),
        ]);
    }

    /**
     * Get user agent for device identification.
     */
    private function getUserAgent(): string
    {
        $userAgent = $this->header('User-Agent', 'Unknown Device');

        // Extract meaningful device info
        if (str_contains($userAgent, 'Mobile')) {
            return 'Mobile Device';
        } elseif (str_contains($userAgent, 'Tablet')) {
            return 'Tablet Device';
        } elseif (str_contains($userAgent, 'Chrome')) {
            return 'Chrome Browser';
        } elseif (str_contains($userAgent, 'Firefox')) {
            return 'Firefox Browser';
        } elseif (str_contains($userAgent, 'Safari')) {
            return 'Safari Browser';
        }

        return 'Web Browser';
    }
}
