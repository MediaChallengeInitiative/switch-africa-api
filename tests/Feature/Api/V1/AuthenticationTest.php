<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Illuminate\Support\Facades\Hash;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    private string $apiPrefix = '/api/v1';

    /**
     * Test user registration with valid data
     */
    public function test_user_can_register_with_valid_data(): void
    {
        $userData = [
            'name' => $this->faker->name(),
            'email' => 'test@example.com', // Use a simple email to avoid DNS validation issues
            'phone' => '+256701234567',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'country_code' => 'UG',
            'language' => 'en',
            'timezone' => 'Africa/Kampala',
            'terms_accepted' => true,
            'device_name' => 'API Test Device'
        ];

        $response = $this->postJson($this->apiPrefix . '/auth/register', $userData);

        $response->assertStatus(201)
                ->assertJsonStructure([
                    'message',
                    'data' => [
                        'user' => [
                            'id',
                            'name',
                            'country_code',
                            'language',
                            'created_at'
                        ],
                        'token',
                        'token_type',
                        'expires_at'
                    ]
                ]);

        $this->assertDatabaseHas('users', [
            'email' => $userData['email'],
            'phone' => $userData['phone'],
            'country_code' => $userData['country_code']
        ]);
    }

    /**
     * Test user registration with invalid data
     */
    public function test_user_registration_fails_with_invalid_data(): void
    {
        $userData = [
            'name' => '',
            'email' => 'invalid-email',
            'password' => '123',
            'country_code' => 'INVALID'
        ];

        $response = $this->postJson($this->apiPrefix . '/auth/register', $userData);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name', 'email', 'password', 'country_code']);
    }

    /**
     * Test user login with valid credentials
     */
    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('SecurePassword123!')
        ]);

        $loginData = [
            'login' => 'test@example.com',
            'password' => 'SecurePassword123!',
            'device_name' => 'API Test Device'
        ];

        $response = $this->postJson($this->apiPrefix . '/auth/login', $loginData);

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'message',
                    'data' => [
                        'user',
                        'token',
                        'token_type',
                        'expires_at'
                    ]
                ]);
    }

    /**
     * Test user login with invalid credentials
     */
    public function test_user_login_fails_with_invalid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('SecurePassword123!')
        ]);

        $loginData = [
            'login' => 'test@example.com',
            'password' => 'wrongpassword',
            'device_name' => 'API Test Device'
        ];

        $response = $this->postJson($this->apiPrefix . '/auth/login', $loginData);

        $response->assertStatus(401)
                ->assertJson([
                    'message' => 'Invalid credentials'
                ]);
    }

    /**
     * Test user can access protected routes with valid token
     */
    public function test_user_can_access_protected_routes_with_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('API Test Token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->getJson($this->apiPrefix . '/user');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'data' => [
                        'id',
                        'name',
                        'country_code'
                    ]
                ]);
    }

    /**
     * Test protected routes reject invalid tokens
     */
    public function test_protected_routes_reject_invalid_tokens(): void
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json'
        ])->getJson($this->apiPrefix . '/user');

        $response->assertStatus(401);
    }

    /**
     * Test user can logout successfully
     */
    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('API Test Token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->postJson($this->apiPrefix . '/auth/logout');

        $response->assertStatus(200)
                ->assertJson([
                    'message' => 'Successfully logged out'
                ]);

        // Verify token is revoked
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json'
        ])->getJson($this->apiPrefix . '/user');

        $response->assertStatus(401);
    }

    /**
     * Test phone number login functionality
     */
    public function test_user_can_login_with_phone_number(): void
    {
        $user = User::factory()->create([
            'phone' => '+256701234567',
            'password' => Hash::make('SecurePassword123!')
        ]);

        $loginData = [
            'login' => '+256701234567',
            'password' => 'SecurePassword123!',
            'device_name' => 'API Test Device'
        ];

        $response = $this->postJson($this->apiPrefix . '/auth/login', $loginData);

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'message',
                    'data' => [
                        'user',
                        'token'
                    ]
                ]);
    }

    /**
     * Test registration with African country codes
     */
    public function test_registration_supports_african_countries(): void
    {
        $africanCountries = ['NG', 'KE', 'GH', 'UG', 'TZ', 'ZA', 'EG', 'MA'];

        foreach ($africanCountries as $index => $countryCode) {
            $userData = [
                'name' => $this->faker->name(),
                'email' => "test{$index}@example.com",
                'phone' => '+256701234' . str_pad((string)$index, 3, '0', STR_PAD_LEFT),
                'password' => 'SecurePassword123!',
                'password_confirmation' => 'SecurePassword123!',
                'country_code' => $countryCode,
                'language' => 'en',
                'timezone' => 'Africa/Kampala',
                'terms_accepted' => true,
                'device_name' => 'API Test Device'
            ];

            $response = $this->postJson($this->apiPrefix . '/auth/register', $userData);

            $response->assertStatus(201);

            $this->assertDatabaseHas('users', [
                'email' => $userData['email'],
                'country_code' => $countryCode
            ]);
        }
    }
}
