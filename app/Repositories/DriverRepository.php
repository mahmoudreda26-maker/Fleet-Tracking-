<?php

namespace App\Repositories;

use App\Company\CompanyContext;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class DriverRepository
{
    public function __construct(protected CompanyContext $companyContext) {}

    public function getDrivers()
    {
        $companyId = $this->companyContext->id();

        $query = User::where('role', 'driver')
            ->where('company_id', $companyId)
            ->with(['vehicle', 'company']);

        return $query->paginate(10);
    }


    public function getDriver(string $id)
    {
        $companyId = $this->companyContext->id();

        return User::where('role', 'driver')
            ->where('company_id', $companyId)
            ->with(['vehicle', 'company'])
            ->findOrFail($id);
    }

    public function addDriver(array $data)
    {
        $companyId = $this->companyContext->id();

        $data['role'] = 'driver';
        $data['company_id'] = $companyId;

        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'phone' => $data['phone'] ?? null,
            'role' => 'driver',
            'company_id' => $companyId,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    public function updateDriver(array $data, string $id)
    {
        $companyId = $this->companyContext->id();

        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        $driver = User::where('role', 'driver')
            ->where('company_id', $companyId)
            ->findOrFail($id);
        $driver->update($data);
        return $driver->fresh();
    }

    public function deleteDriver(string $id)
    {
        $companyId = $this->companyContext->id();

        $driver = User::where('role', 'driver')
            ->where('company_id', $companyId)
            ->findOrFail($id);
        return $driver->delete();
    }
}
