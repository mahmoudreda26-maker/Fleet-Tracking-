<?php

namespace App\Services;

use App\Company\CompanyContext;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Http\Request;

class LoginHistoryService
{
    public function __construct(protected CompanyContext $companyContext) {}

    public function store(User $user, Request $request)
    {
        $history = LoginHistory::create([
            'user_id' => $user->id,
            'login_at' => now(),
            'logout_at' => null,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $history;
    }

    public function updateLogout(User $user)
    {
        $history = $user->login_histories()
            ->whereNull('logout_at')
            ->latest('login_at')
            ->first();

        if ($history) {
            $history->update([
                'logout_at' => now(),
            ]);
        }
    }
    public function getUserHistory(User $user)
    {
        return $user->login_histories()
            ->latest('login_at')
            ->paginate(15);
    }

    public function getLastLogin(User $user)
    {
        return $user->login_histories()
            ->latest('login_at')
            ->first();
    }
    public function deleteOldHistory()
    {
        $companyId = $this->companyContext->id();

        return LoginHistory::whereIn('user_id', function ($query) use ($companyId) {
            $query->select('id')
                ->from('users')
                ->where('company_id', $companyId);
        })
        ->where('login_at', '<', now()->subYear())
        ->delete();
    }
}
