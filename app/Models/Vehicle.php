<?php

namespace App\Models;

use App\Models\ActivityLog;
use App\Models\Location;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Vehicle extends Model
{
    use HasFactory, BelongsToCompany, HasUuids;

    protected $casts = [
        'last_heartbeat_at' => 'datetime',
        'offline_notified_at' => 'datetime',
        'is_offline' => 'boolean',
    ];
    
    protected $fillable = [
         'company_id',
        'user_id',
        'plate_number',
        'model',
        'type',
        'status',
        'year',
        'last_heartbeat_at',
        'is_offline',
        'offline_notified_at',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function locations()
    {
        return $this->hasMany(Location::class);
    }
    public function latestLocation()
    {
        return $this->hasOne(Location::class)->latestOfMany();
    }
    public function driver(): BelongsTo
    {

        return $this->belongsTo(User::class, 'user_id');
    }

    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }
    public function trackingSessions(): HasMany
    {
        return $this->hasMany(TrackingSession::class);
    }

  

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * تحديد ما إذا كانت المركبة متصلة بالإنترنت بناءً على آخر Heartbeat.
     * تُعتبر المركبة متصلة إذا كان آخر Heartbeat خلال فترة المهلة (دقائق).
     */
    public function isOnline(int $timeoutMinutes = 5): bool
    {
        if (!$this->last_heartbeat_at) {
            return false;
        }

        return $this->last_heartbeat_at->gte(now()->subMinutes($timeoutMinutes));
    }

    /**
     * تحديث وقت最後 Heartbeat للمركبة.
     */
    public function recordHeartbeat(): void
    {
        $this->update([
            'last_heartbeat_at' => now(),
        ]);
    }

    /**
     * تحديد المركبة كغير متصلة وحفظ الحالة في قاعدة البيانات.
     */
    public function markAsOffline(): void
    {
        $this->update([
            'is_offline' => true,
            'offline_notified_at' => now(),
        ]);
    }

    /**
     * تحديد المركبة كمتصلة وإزالة حالة الانقطاع.
     */
    public function markAsOnline(): void
    {
        $this->update([
            'is_offline' => false,
            'offline_notified_at' => null,
        ]);
    }

    /**
     * التحقق مما إذا كانت المركبة قد أُبلغ عن انقطاعها بالفعل.
     */
    public function wasOfflineNotified(): bool
    {
        return $this->is_offline && $this->offline_notified_at !== null;
    }
}
