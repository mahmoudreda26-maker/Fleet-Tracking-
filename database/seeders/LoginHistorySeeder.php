<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\LoginHistory;
use App\Models\User;
use App\Company\CompanyContext;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class LoginHistorySeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $companies = Company::all();

        foreach ($companies as $company) {
            app(CompanyContext::class)->set($company->id);

            try {
                $users = User::where('company_id', $company->id)
                    ->get();

                foreach ($users as $user) {
                    // التحقق من وجود سجل دخول لهذا المستخدم مسبقاً
                    $existingCount = LoginHistory::where('user_id', $user->id)
                        ->count();

                    if ($existingCount > 0) {
                        continue;
                    }

                    LoginHistory::create([
                        'user_id' => $user->id,
                        'login_at' => now()->subDays(mt_rand(1, 7)),
                        'logout_at' => now()->subDays(mt_rand(1, 7))->addHours(2),
                        'ip_address' => '192.168.1.' . mt_rand(1, 254),
                        'user_agent' => 'Mozilla/5.0 (Test Browser)',
                    ]);
                }
            } finally {
                app(CompanyContext::class)->clear();
            }
        }
    }
}
