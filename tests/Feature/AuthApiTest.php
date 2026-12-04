<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_via_api(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => bcrypt('password123'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'user@example.com',
            'password' => 'password123',
        ]);

        $response->assertOk();
    }

    public function test_active_admin_can_sign_in_with_username(): void
    {
        User::factory()->create([
            'username' => 'portal-admin',
            'role' => 'admin',
            'status' => 'active',
            'password' => bcrypt('example-password'),
        ]);

        $this->postJson('/api/login', ['username' => 'portal-admin', 'password' => 'incorrect'])
            ->assertUnauthorized();
        $this->postJson('/api/login', ['username' => 'portal-admin', 'password' => 'example-password'])
            ->assertOk()->assertJsonStructure(['data']);
    }

    public function test_username_sign_in_denies_staff_and_inactive_admins(): void
    {
        foreach ([['staff', 'active'], ['admin', 'inactive']] as [$role, $status]) {
            $user = User::factory()->create([
                'role' => $role,
                'status' => $status,
                'password' => bcrypt('example-password'),
            ]);

            $this->postJson('/api/login', ['username' => $user->username, 'password' => 'example-password'])
                ->assertUnauthorized();
        }
    }

    public function test_unauthenticated_user_cannot_access_user_route(): void
    {
        $response = $this->getJson('/api/user');

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_access_user_route(): void
    {
        $user = User::factory()->create();
        $token = auth('api')->login($user);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/user');

        $response->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email);
    }

    public function test_user_can_logout_via_api(): void
    {
        $user = User::factory()->create();
        $token = auth('api')->login($user);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/logout');

        $response->assertOk();
    }
}
