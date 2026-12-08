<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class DriverRepository
{
    public function getDrivers(array $filters = [])
    {
        $query = User::where('role', 'driver')
            ->with(['vehicle', 'company']);

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->paginate(10);
    }

    public function getDriver(string $id)
    {
        return User::where('role', 'driver')
            ->with(['vehicle', 'company'])
            ->findOrFail($id);
    }

    public function addDriver(array $data)
    {
        $data['role'] = 'driver';

        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'phone' => $data['phone'] ?? null,
            'role' => 'driver',
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    public function updateDriver(array $data, string $id)
    {
        if (isset($data['password'])) {
            $data['password'] = $data['password'];
        }

        $driver = User::where('role', 'driver')
            ->findOrFail($id);
        $driver->update($data);
        return $driver->fresh();
    }

    public function deleteDriver(string $id)
    {
        $driver = User::where('role', 'driver')
            ->findOrFail($id);
        return $driver->delete();
    }
}
