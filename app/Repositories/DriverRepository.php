<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class DriverRepository
{
    public function getDrivers()
    {
        return User::where('role', 'driver')
            ->with(['vehicle', 'company'])
            ->paginate(10);
    }

    public function getDriver(string $id)
    {
        return User::where('role', 'driver')
            ->with(['vehicle', 'company'])
            ->findOrFail($id);
    }

    public function addDriver(array $data)
    {
        $data['password'] = Hash::make($data['password']);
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
            $data['password'] = Hash::make($data['password']);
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
