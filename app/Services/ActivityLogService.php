<?php

namespace App\Services;

use App\Company\CompanyContext;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class ActivityLogService
{
    public function __construct(
        protected CompanyContext $companyContext
    ) {}

    public function log(
        User $user,
        Model $subject,
        string $event,
        ?string $description = null,
        ?Request $request = null
    ): ActivityLog {
        return ActivityLog::create([
            'user_id'     => $user->id,
            'company_id'  => $this->companyContext->id(),
            'subject_type'=> $subject::class,
            'subject_id'  => $subject->getKey(),
            'event'       => $event,
            'description' => $description,
            'ip_address'  => $request?->ip(),
            'user_agent'  => $request?->userAgent(),
        ]);
    }

    public function getAll(int $perPage = 15): LengthAwarePaginator
    {
        $companyId = $this->companyContext->id();

        return ActivityLog::where('company_id', $companyId)
            ->with(['user', 'subject'])
            ->latest()
            ->paginate($perPage);
    }

    public function show(ActivityLog $activityLog): ActivityLog
    {
        $companyId = $this->companyContext->id();

        if ($activityLog->company_id !== $companyId) {
            abort(404);
        }

        return $activityLog->load(['user', 'subject']);
    }
}
