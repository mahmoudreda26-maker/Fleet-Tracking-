<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Company\CompanyContext;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class NotificationSeeder extends Seeder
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
                    // التحقق من وجود إشعارات لهذا المستخدم مسبقاً
                    $existingCount = Notification::where('notifiable_type', User::class)
                        ->where('notifiable_id', $user->id)
                        ->count();

                    if ($existingCount > 0) {
                        continue;
                    }

                    Notification::create([
                        'company_id' => $company->id,
                        'notifiable_type' => User::class,
                        'notifiable_id' => $user->id,
                        'type' => 'App\Notifications\TrackingSessionStartedNotification',
                        'data' => [
                            'title' => 'تم بدء جلسة تتبع جديدة',
                            'body' => 'تم بدء جلسة تتبع لمركبتك.',
                        ],
                        'read_at' => null,
                    ]);
                }
            } finally {
                app(CompanyContext::class)->clear();
            }
        }
    }
}
