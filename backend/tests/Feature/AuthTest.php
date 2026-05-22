<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_login_returns_token(): void
    {
        $org = $this->seedPermissions();

        $user = User::create([
            'organization_id' => $org->id,
            'name' => 'Test User',
            'email' => 'test@alektra.com.bd',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'test@alektra.com.bd',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['success', 'data' => ['token', 'user']]);
    }
}
