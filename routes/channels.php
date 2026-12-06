<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

/**
 * قناة المركبات معزولة حسب الشركة.
 * يمكن لمدير الشركة فقط الاشتراك في قناة مركبات شركته.
 */
Broadcast::channel('vehicles.{companyId}', function (User $user, $companyId) {
    if (!$user->hasRole('manager')) {
        return false;
    }

    return (string) $user->company_id === (string) $companyId;
});
