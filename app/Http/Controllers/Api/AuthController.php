<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Services\FailedLoginAttemptService;
use App\Services\LoginHistoryServiec;
use App\Services\RefreshTokenService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;


class AuthController extends Controller
{
    use ApiResponse;

    public function login(
        LoginRequest $request,
        AuthService $authService,
        RefreshTokenService $refreshTokenService,
        LoginHistoryServiec $loginHistoryServiec,
        FailedLoginAttemptService $failedLoginAttemptService
    ) {
        $data = $authService->login(
            $request->validated(),
            $refreshTokenService,
            $loginHistoryServiec,
            $failedLoginAttemptService,
            $request,
        );

        return $this->success([
            'user' => new UserResource($data['user']),
            'token' => $data['token'],
            'refresh_token' => $data['refresh_token'],
        ], 'Login successful');
    }

    public function refresh(Request $request, AuthService $authService): JsonResponse
    {
        $request->validate([
            'refresh_token' => ['required', 'string'],
        ]);

        $data = $authService->refresh($request->input('refresh_token'));

        return $this->success([
            'user' => new UserResource($data['user']),
            'token' => $data['token'],
            'refresh_token' => $data['refresh_token'],
        ], 'Token refreshed successfully.');
    }

    public function logout(
        AuthService $authService,
        RefreshTokenService $refreshTokenService
    ) {
        $authService->logout($refreshTokenService);

        return $this->success(null, 'Logout successful');
    }

    public function me(AuthService $authService)
    {
        $user = $authService->me();

        return $this->success(
            new UserResource($user),
            'User data fetched successfully'
        );
    }
}
