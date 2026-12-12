<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Resources\UserResource;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\LoginAttempt;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\UserSession;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

class AuthController extends ApiController
{
    public function __construct(
        protected UserRepositoryInterface $users
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->users->findByEmail($request->validated('email'));

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            LoginAttempt::create([
                'email' => $request->validated('email'),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'successful' => false,
                'failure_reason' => 'invalid_credentials',
                'attempted_at' => now(),
            ]);

            if ($user) {
                AuditLog::create([
                    'organization_id' => $user->organization_id,
                    'user_id' => $user->id,
                    'event' => 'auth.login_failed',
                    'auditable_type' => User::class,
                    'auditable_id' => $user->id,
                    'module' => 'core',
                    'description' => 'Failed login attempt',
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials',
                'errors' => ['email' => ['The provided credentials are incorrect.']],
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Account is inactive',
            ], 403);
        }

        app()->instance('current_organization_id', $user->organization_id);

        $tokenResult = $user->createToken('api-token', ['*']);
        $token = $tokenResult->plainTextToken;

        $user->update([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        UserSession::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'token_id' => (string) $tokenResult->accessToken->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'device_type' => $request->header('X-Device-Type', 'web'),
            'last_activity_at' => now(),
            'is_active' => true,
        ]);

        LoginAttempt::create([
            'email' => $user->email,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'successful' => true,
            'attempted_at' => now(),
        ]);

        AuditLog::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'event' => 'auth.login',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'module' => 'core',
            'description' => 'User logged in',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        activity()
            ->causedBy($user)
            ->performedOn($user)
            ->log('logged in');

        $message = $user->must_change_password
            ? 'Login successful. Password change required before using the application.'
            : 'Login successful';

        return $this->success([
            'token' => $token,
            'token_type' => 'Bearer',
            'must_change_password' => (bool) $user->must_change_password,
            'user' => new UserResource($user->load('roles', 'permissions', 'organization', 'employee')),
        ], $message);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token) {
            UserSession::query()
                ->where('user_id', $request->user()->id)
                ->where('token_id', (string) $token->id)
                ->update(['is_active' => false]);

            $token->delete();
        }

        AuditLog::create([
            'organization_id' => $request->user()->organization_id,
            'user_id' => $request->user()->id,
            'event' => 'auth.logout',
            'auditable_type' => User::class,
            'auditable_id' => $request->user()->id,
            'module' => 'core',
            'description' => 'User logged out',
            'ip_address' => $request->ip(),
        ]);

        return $this->success(null, 'Logged out successfully');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles', 'permissions', 'organization', 'employee');

        UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->latest()
            ->limit(1)
            ->update(['last_activity_at' => now()]);

        return $this->success(new UserResource($user));
    }

    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->user()->currentAccessToken()?->delete();
        $token = $user->createToken('api-token', ['*'])->plainTextToken;

        return $this->success([
            'token' => $token,
            'token_type' => 'Bearer',
        ], 'Token refreshed');
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update([
            'password' => $request->validated('password'),
            'must_change_password' => false,
            'password_set_at' => now(),
        ]);
        $user->tokens()->delete();
        UserSession::query()
            ->where('user_id', $user->id)
            ->update(['is_active' => false]);

        return $this->success(null, 'Password updated successfully. Please sign in again.');
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        if ($user) {
            $token = Password::createToken($user);
            $user->notify(new ResetPasswordNotification($token));
        }

        return $this->success(
            null,
            'If an account exists for that email, a reset link has been sent.'
        );
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => $password])->save();
                $user->tokens()->delete();
                UserSession::query()
                    ->where('user_id', $user->id)
                    ->update(['is_active' => false]);
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return $this->error(__($status), 422);
        }

        return $this->success(null, 'Password has been reset. You may now log in.');
    }

    public function sendVerification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $this->success(null, 'Email already verified.');
        }

        $request->user()->notify(new VerifyEmailNotification);

        return $this->success(null, 'Verification email sent.');
    }

    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals($hash, sha1($user->email))) {
            return $this->error('Invalid verification link', 403);
        }

        if (! $request->hasValidSignature()) {
            return $this->error('Verification link expired', 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $this->success(null, 'Email verified successfully.');
    }
}
