<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

class AuthAndProfileTest extends ApiTestCase
{
    public function test_signup_creates_regular_user_with_zero_deposit_and_bearer_token(): void
    {
        $response = $this->assertApiContract($this->withHeaders($this->apiHeaders('en'))
            ->postJson('/api/signup', [
                'name' => 'New Reader',
                'phone' => '0912345678',
                'password' => 'password123',
            ]), 201, 'en');

        $response->assertJsonPath('user.role', UserRole::User->value)
            ->assertJsonPath('user.role_name', 'user')
            ->assertJsonPath('user.deposit', 0)
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['token', 'expires_in']);

        $user = User::where('phone', '0912345678')->firstOrFail();
        $this->assertEquals(0, (float) $user->deposit);
        $this->assertInstanceOf(PersonalAccessToken::class, $user->tokens()->first());
    }

    public function test_signup_rejects_duplicate_phone_and_invalid_inputs(): void
    {
        $existing = $this->createUserWithDeposit(10, ['phone' => '0912345678']);

        $this->assertApiContract($this->withHeaders($this->apiHeaders())
            ->postJson('/api/signup', [
                'name' => 'Duplicate',
                'phone' => $existing->phone,
                'password' => 'password123',
            ]), 422)
            ->assertJsonValidationErrors('phone');

        foreach (['09123456', '09123456789', '09123456a7', '0812345678', '091234567', '', '123'] as $phone) {
            $this->assertApiContract($this->withHeaders($this->apiHeaders())
                ->postJson('/api/signup', [
                    'name' => 'Invalid Phone',
                    'phone' => $phone,
                    'password' => 'password123',
                ]), 422)
                ->assertJsonValidationErrors('phone');
        }

        $this->assertApiContract($this->withHeaders($this->apiHeaders())
            ->postJson('/api/signup', [
                'name' => 'Short Password',
                'phone' => '0912998877',
                'password' => '12345',
            ]), 422)
            ->assertJsonValidationErrors('password');

        $this->assertApiContract($this->withHeaders($this->apiHeaders())
            ->postJson('/api/signup', [
                'name' => str_repeat('a', 51),
                'phone' => '0912887766',
                'password' => 'password123',
            ]), 422)
            ->assertJsonValidationErrors('name');

        $this->assertApiContract($this->withHeaders($this->apiHeaders())
            ->postJson('/api/signup', [
                'name' => str_repeat('a', 50),
                'phone' => '0912776655',
                'password' => 'password123',
            ]), 201);
    }

    public function test_login_returns_role_and_deposit_for_user_and_admin(): void
    {
        $user = $this->createUserWithDeposit(42.50, ['phone' => '0900000000']);
        $admin = $this->createAdmin(['phone' => '0900000001']);

        $userLogin = $this->assertApiContract($this->withHeaders($this->apiHeaders('en'))
            ->postJson('/api/login', ['phone' => $user->phone, 'password' => 'password']), 200, 'en');

        $userLogin->assertJsonPath('user.user_id', $user->id)
            ->assertJsonPath('user.role', UserRole::User->value)
            ->assertJsonPath('user.role_name', 'user')
            ->assertJsonPath('user.deposit', 42.50)
            ->assertJsonStructure(['token', 'token_type', 'expires_in']);

        $adminLogin = $this->assertApiContract($this->withHeaders($this->apiHeaders('ar'))
            ->postJson('/api/login', ['phone' => $admin->phone, 'password' => 'password']), 200, 'ar');

        $adminLogin->assertJsonPath('user.role', UserRole::Admin->value)
            ->assertJsonPath('user.role_name', 'admin')
            ->assertJsonPath('user.deposit', null);
    }

    public function test_login_rejects_wrong_password_nonexistent_phone_and_bad_phone_format(): void
    {
        $user = $this->createUserWithDeposit(10, ['phone' => '0900000000']);

        $this->assertApiContract($this->withHeaders($this->apiHeaders('ar'))
            ->postJson('/api/login', ['phone' => $user->phone, 'password' => 'wrongpassword']), 401, 'ar')
            ->assertJsonPath('message', 'Invalid phone or password');

        $this->assertApiContract($this->withHeaders($this->apiHeaders('en'))
            ->postJson('/api/login', ['phone' => '0911111111', 'password' => 'password']), 401, 'en');

        $this->assertApiContract($this->withHeaders($this->apiHeaders())
            ->postJson('/api/login', ['phone' => '123', 'password' => 'password']), 422);
    }

    public function test_current_user_returns_full_user_dto_without_language_field(): void
    {
        $user = $this->createUserWithDeposit(12.25, ['name' => 'Reader One', 'phone' => '0900000010']);
        $admin = $this->createAdmin(['name' => 'Library Admin', 'phone' => '0900000011']);

        $userResponse = $this->assertApiContract($this->actingAsApi($user, 'en')->getJson('/api/user'), 200, 'en');
        $userResponse->assertJsonPath('user.user_id', $user->id)
            ->assertJsonPath('user.name', 'Reader One')
            ->assertJsonPath('user.phone', '0900000010')
            ->assertJsonPath('user.role', UserRole::User->value)
            ->assertJsonPath('user.role_name', 'user')
            ->assertJsonPath('user.deposit', 12.25);
        $this->assertArrayNotHasKey('language', $userResponse->json('user'));

        $adminResponse = $this->assertApiContract($this->actingAsApi($admin, 'ar')->getJson('/api/user'), 200, 'ar');
        $adminResponse->assertJsonPath('user.role', UserRole::Admin->value)
            ->assertJsonPath('user.role_name', 'admin')
            ->assertJsonPath('user.deposit', null);
    }

    public function test_logout_revokes_only_the_active_bearer_token(): void
    {
        $user = $this->createUserWithDeposit();
        $firstToken = $user->createToken('first', ['*'], now()->addDay())->plainTextToken;
        $secondToken = $user->createToken('second', ['*'], now()->addDay())->plainTextToken;

        $this->assertApiContract($this->withHeaders(array_merge($this->apiHeaders(), [
            'Authorization' => 'Bearer '.$firstToken,
        ]))->postJson('/api/logout'), 200);

        $this->app['auth']->forgetGuards();
        $this->assertApiContract($this->withHeaders(array_merge($this->apiHeaders(), [
            'Authorization' => 'Bearer '.$firstToken,
        ]))->getJson('/api/user'), 401);

        $this->app['auth']->forgetGuards();
        $this->assertApiContract($this->withHeaders(array_merge($this->apiHeaders(), [
            'Authorization' => 'Bearer '.$secondToken,
        ]))->getJson('/api/user'), 200);

        $this->assertSame(1, PersonalAccessToken::count());
    }
}
