<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class FailedLoginAttempt extends Model
{
    use HasUuids;
    public $timestamps = false;
    protected $fillable = [
        'email',
        'ip_address',
        'user_agent',
        'reason',
        'attempted_at'
    ];
}
