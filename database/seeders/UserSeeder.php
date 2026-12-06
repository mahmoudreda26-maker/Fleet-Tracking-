<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use App\Company\CompanyContext;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $companies = [
            ['name' => 'الشركة أ', 'slug' => 'company-a'],
            ['name' => 'الشركة ب', 'slug' => 'company-b'],
        ];

        foreach ($companies as $companyData) {
            $company = Company::firstOrCreate(
                ['slug' => $companyData['slug']],
                $companyData
            );

            app(CompanyContext::class)->set($company->id);

            try {
                $managerEmail = 'manager.' . $company->slug . '@test.com';
                $driverEmail = 'driver.' . $company->slug . '@test.com';
                $password = Hash::make('password');

                // تجاوز Global Scope للبحث عن المستخدمين الموجودين (قد تكون company_id = NULL)
                $manager = User::withoutGlobalScopes()->where('email', $managerEmail)->first();
                if (!$manager) {
                    $manager = User::create([
                        'name' => 'مدير ' . $company->name,
                        'email' => $managerEmail,
                        'password' => $password,
                        'role' => 'manager',
                        'is_active' => true,
                    ]);
                }
                if (!$manager->company_id) {
                    $manager->update(['company_id' => $company->id]);
                }
                if (!$manager->password) {
                    $manager->update(['password' => $password]);
                }

                $driver = User::withoutGlobalScopes()->where('email', $driverEmail)->first();
                if (!$driver) {
                    $driver = User::create([
                        'name' => 'سائق ' . $company->name,
                        'email' => $driverEmail,
                        'password' => $password,
                        'role' => 'driver',
                        'is_active' => true,
                    ]);
                }
                if (!$driver->company_id) {
                    $driver->update(['company_id' => $company->id]);
                }
                if (!$driver->password) {
                    $driver->update(['password' => $password]);
                }
            } finally {
                app(CompanyContext::class)->clear();
            }
        }
    }
}
