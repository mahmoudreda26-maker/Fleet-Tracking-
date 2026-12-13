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

    const STATUS_PENDING = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_PROCESSED = 'processed';
    const STATUS_SKIPPED = 'skipped';
    const STATUS_FAILED = 'failed';

    protected $fillable = [
         'company_id',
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
        'processing_status',
        'processing_token',
        'processing_started_at',
        'processing_attempts',
        'last_processing_error',
        'processing_skip_reason',
        'processed_at',
    ];

    protected $casts = [
        'processed_at' => 'datetime',
        'processing_started_at' => 'datetime',
        'processing_attempts' => 'integer',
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

    public function scopePending($query)
    {
        return $query->where('processing_status', self::STATUS_PENDING);
    }

    public function scopeProcessing($query)
    {
        return $query->where('processing_status', self::STATUS_PROCESSING);
    }

    public function scopeProcessed($query)
    {
        return $query->where('processing_status', self::STATUS_PROCESSED);
    }

    public function scopeSkipped($query)
    {
        return $query->where('processing_status', self::STATUS_SKIPPED);
    }

    public function scopeFailed($query)
    {
        return $query->where('processing_status', self::STATUS_FAILED);
    }

    public function scopeNotProcessedOrSkipped($query)
    {
        return $query->whereNotIn('processing_status', [
            self::STATUS_PROCESSED,
            self::STATUS_SKIPPED,
        ]);
    }

    public function scopeStuckProcessing($query, int $leaseMinutes = 30)
    {
        return $query->where('processing_status', self::STATUS_PROCESSING)
            ->where('updated_at', '<', now()->subMinutes($leaseMinutes));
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

    /**
     * تحديد ما إذا كانت هذه الموقع في حالة تسمح بإعادة المعالجة.
     */
    public function isRetryable(): bool
    {
        return in_array($this->processing_status, [
            self::STATUS_PENDING,
            self::STATUS_FAILED,
            self::STATUS_PROCESSING,
        ], true);
    }

    /**
     * تحديد ما إذا كانت حالة المعالجة نهائية (لا يجب إعادة معالجتها).
     */
    public function isFinal(): bool
    {
        return in_array($this->processing_status, [
            self::STATUS_PROCESSED,
            self::STATUS_SKIPPED,
        ], true);
    }
}
