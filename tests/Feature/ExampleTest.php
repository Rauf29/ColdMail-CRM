<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_returns_successful_response(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
    }

    public function test_public_homepage_and_legal_pages_are_accessible_without_login(): void
    {
        $this->get('/')->assertStatus(200)->assertSee('TPS Email and Call');
        $this->get('/privacy-policy')->assertStatus(200)->assertSee('Google API Services User Data Policy');
        $this->get('/terms')->assertStatus(200)->assertSee('Terms of Service');
    }

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_user_can_access_dashboard(): void
    {
        $user = User::create([
            'name' => 'Agency Owner',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);

        $response = $this->actingAs($user)->get('/dashboard');
        $response->assertStatus(200);
    }

    public function test_authenticated_user_can_access_campaigns_create(): void
    {
        $user = User::create([
            'name' => 'Agency Owner',
            'email' => 'admin2@agency.com',
            'password' => 'secret123',
            'role' => 'admin',
        ]);

        $response = $this->actingAs($user)->get('/campaigns/create');
        $response->assertStatus(200);
    }
}
