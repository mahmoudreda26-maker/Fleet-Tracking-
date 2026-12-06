<?php

namespace App\Models;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Facades\Hash;

class TrackingSession extends Model
{
    use HasFactory, BelongsToCompany, HasUuids;

    protected $fillable = [
        'driver_id',
        'vehicle_id',
        'tracking_instance_id',
        'instance_secret',
        'started_at',
        'ended_at',
        'end_request_id',
        'end_notification_sent',
        'status',
        'created_at'
    ];

    protected $hidden = [
        'instance_secret',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'total_distance' => 'float',
        'created_at' => 'datetime',
        'end_request_id' => 'string',
        'end_notification_sent' => 'boolean',
    ];

    /**
     * تشفير سر التكامل قبل الحفظ في قاعدة البيانات.
     */
    public function setInstanceSecretAttribute(?string $value): void
    {
        $this->attributes['instance_secret'] = $value ? Hash::make($value) : null;
    }

    /**
     * مقارنة آمنة لسر التكامل ضد هجمات التوقيت.
     */
    public function verifyInstanceSecret(?string $secret): bool
    {
        if ($secret === null || $this->instance_secret === null) {
            return false;
        }

        return Hash::check($secret, $this->instance_secret);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
