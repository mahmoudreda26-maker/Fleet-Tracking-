<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\SendWelcomeEmail;
use App\Models\RefreshToken;
use App\Models\User;
use App\Support\ApiErrorCode;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{

    public function login(
        array $credentials,
        RefreshTokenService $refreshTokenService,
        LoginHistoryServiec $loginHistoryServiec,
        FailedLoginAttemptService $failedLoginAttemptService,
        Request $request,
    ) {
        if (!Auth::attempt($credentials)) {
            $failedLoginAttemptService->store(
                $credentials['email'],
                $request->ip(),
                $request->userAgent(),
                'invalid_credentials'
            );

            throw ValidationException::withMessages([
                'email' => ['Invalid credentials.'],
            ]);
        }

        $user = Auth::user();

        if (!$user->is_active) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => ['Account is disabled.'],
            ]);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        $loginHistoryServiec->store($user, $request);

        $refreshToken = $refreshTokenService->issue($user);

        return [
            'user' => $user,
            'token' => $token,
            'refresh_token' => $refreshToken,
        ];
    }

    public function refresh(string $refreshToken): array
    {
        $hashed = hash('sha256', $refreshToken);

        // تحديد المستخدم المرتبط بالتوكن قبل الدخول في المعاملة
        $token = RefreshToken::where('token', $hashed)->first();

        if (!$token) {
            throw ApiException::make(
                ApiErrorCode::REFRESH_TOKEN_INVALID,
                'Invalid refresh token.'
            );
        }

        // معاملة واحدة تغطي: قفل المستخدم، Rotation، إنشاء Access Token
        $result = DB::transaction(function () use ($token) {
            // قفل سجل المستخدم — يسلّط جميع عمليات المصادقة المتزامنة لهذا المستخدم
            $lockedUser = User::where('id', $token->user_id)->lockForUpdate()->first();

            // إعادة قراءة Refresh Token بعد الحصول على قفل المستخدم
            $refreshTokenRecord = RefreshToken::where('id', $token->id)->lockForUpdate()->first();

            if (!$refreshTokenRecord) {
                throw ApiException::make(
                    ApiErrorCode::REFRESH_TOKEN_INVALID,
                    'Invalid refresh token.'
                );
            }

            // Reuse Detection: التوكن ملغى مسبقاً
            if ($refreshTokenRecord->revoked_at !== null) {
                // إلغاء جميع Refresh Tokens و Sanctum Access Tokens داخل نفس المعاملة
                RefreshToken::where('user_id', $lockedUser->id)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);

                $lockedUser->tokens()->delete();

                // إرجاع علم إعادة الاستخدام — يُرمى الاستثناء بعد Commit المعاملة
                return ['reused' => true, 'user' => $lockedUser];
            }

            // التحقق من انتهاء الصلاحية
            if ($refreshTokenRecord->expires_at && $refreshTokenRecord->expires_at->isPast()) {
                throw ApiException::make(
                    ApiErrorCode::REFRESH_TOKEN_EXPIRED,
                    'Refresh token expired.'
                );
            }

            // Rotation: إلغاء التوكن القديم
            $refreshTokenRecord->update(['revoked_at' => now()]);

            // إنشاء Refresh Token جديد مع parent_id
            $newPlain = Str::random(128);
            RefreshToken::create([
                'user_id' => $lockedUser->id,
                'token' => hash('sha256', $newPlain),
                'parent_id' => $refreshTokenRecord->id,
                'expires_at' => Carbon::now()->addDays(20),
                'revoked_at' => null,
            ]);

            // إنشاء Sanctum Access Token داخل نفس المعاملة
            $accessToken = $lockedUser->createToken('auth_token')->plainTextToken;

            return [
                'reused' => false,
                'user' => $lockedUser,
                'token' => $accessToken,
                'refresh_token' => $newPlain,
            ];
        });

        // إذا تم اكتشاف إعادة الاستخدام داخل المعاملة المُCommit، نرمي الاستثناء بعد الانتهاء
        // لضمان حفظ الإلغاء قبل إرجاع HTTP 401
        if ($result['reused'] ?? false) {
            throw ApiException::make(
                ApiErrorCode::REFRESH_TOKEN_REUSED,
                'Refresh token reuse detected. All sessions revoked.'
            );
        }

        return [
            'user' => $result['user'],
            'token' => $result['token'],
            'refresh_token' => $result['refresh_token'],
        ];
    }

    public function logout(
        RefreshTokenService $refreshTokenService
    ) {
        $user = auth()->user();

        DB::transaction(function () use ($user, $refreshTokenService) {
            // قفل المستخدم قبل الإلغاء لمنع تداخل Refresh مع Logout
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();

            // إلغاء جميع Refresh Tokens
            RefreshToken::where('user_id', $lockedUser->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            // إلغاء جميع Sanctum Access Tokens (Logout All Devices)
            $lockedUser->tokens()->delete();
        });
    }

    public function me()
    {
        return auth()->user();
    }
}
