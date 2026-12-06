<?php

namespace App\Models;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Location extends Model
{
    use HasFactory, BelongsToCompany, HasUuids;
    
    protected $fillable = [
        'user_id',
        'vehicle_id',
        'client_uuid',
        'tracking_session_id',
        'latitude',
        'longitude',
        'speed',
        'accuracy',
        'heading',
        'type',
        'recorded_at',
        'received_at',
    ];
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function scopeForVehicle($query, $vehicleId)
    {
        return $query->where('vehicle_id', $vehicleId);
    }

    public function scopeForDate($query, $date)
    {
        return $query->whereDate('recorded_at', $date);
    }
    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }
    public function trackingSession(): BelongsTo
    {
        return $this->belongsTo(TrackingSession::class);
    }
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
