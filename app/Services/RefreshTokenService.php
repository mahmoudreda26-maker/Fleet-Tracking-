<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\RefreshToken;
use App\Models\User;
use App\Support\ApiErrorCode;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RefreshTokenService
{
    public function issue(User $user): string
    {
        $plainRefreshToken = Str::random(128);

        RefreshToken::create([
            'user_id' => $user->id,
            'token' => hash('sha256', $plainRefreshToken),
            'expires_at' => Carbon::now()->addDays(20),
            'revoked_at' => null,
        ]);

        return $plainRefreshToken;
    }

    /**
     * تنفيذ Rotation داخل معاملة خارجية تملكها أدلة الاستدعاء.
     * يجب أن يكون $lockedUser مؤمّناً عبر lockForUpdate() قبل الاستدعاء.
     *
     * @return array{'reused': bool, 'user': User, 'refresh_token'?: string}
     */
    public function rotate(string $plainRefreshToken, ?User $lockedUser = null): array
    {
        $hashed = hash('sha256', $plainRefreshToken);

        // العثور على التوكن عبر الهاش
        $token = RefreshToken::where('token', $hashed)->first();

        if (!$token) {
            throw ApiException::make(
                ApiErrorCode::REFRESH_TOKEN_INVALID,
                'Invalid refresh token.'
            );
        }

        // إذا لم يقدّم الاستدعي مستخدماً مؤمناً، نقفله هنا (نمط مستقل)
        if (!$lockedUser) {
            $lockedUser = User::where('id', $token->user_id)->lockForUpdate()->first();
        }

        // إعادة قراءة التوكن بقفل داخل نطاق المعاملة الخارجية
        $refreshTokenRecord = RefreshToken::where('id', $token->id)->lockForUpdate()->first();

        if (!$refreshTokenRecord) {
            throw ApiException::make(
                ApiErrorCode::REFRESH_TOKEN_INVALID,
                'Invalid refresh token.'
            );
        }

        // Reuse Detection: التوكن ملغى مسبقاً
        if ($refreshTokenRecord->revoked_at !== null) {
            // إلغاء جميع جلسات المستخدم داخل نفس النطاق (سيُCommit مع المعاملة الخارجية)
            $this->revokeAllSessions($lockedUser);

            // إرجاع علم إعادة الاستخدام بدلاً من الرمي داخل المعاملة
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

        return [
            'reused' => false,
            'user' => $lockedUser,
            'refresh_token' => $newPlain,
        ];
    }

    /**
     * إلغاء جميع جلسات المستخدم: جميع Refresh Tokens وجميع Sanctum Access Tokens.
     * يُنفذ داخل نطاق معاملة خارجية يملكها أدلة الاستدعاء.
     */
    public function revokeAllSessions(User $lockedUser): void
    {
        RefreshToken::where('user_id', $lockedUser->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $lockedUser->tokens()->delete(); // إلغاء جميع Sanctum Personal Access Tokens
    }

    public function revoke(User $user): void
    {
        RefreshToken::where('user_id', $user->id)->whereNull('revoked_at')
            ->update([
                'revoked_at' => now(),
            ]);
    }
}
