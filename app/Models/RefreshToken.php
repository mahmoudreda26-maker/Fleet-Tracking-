<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class RefreshToken extends Model
{
    use HasUuids;
    protected $fillable = ['user_id', 'token', 'parent_id', 'expires_at', 'revoked_at'];

    public function user(){
        return $this->belongsTo(User::class);
    }
}
