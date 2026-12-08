<?php

namespace App\Console\Commands;

use App\Company\CompanyContext;
use App\Models\Company;
use App\Models\Location;
use App\Jobs\ProcessLocationJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessPendingLocations extends Command
{
    protected $signature = 'locations:process-pending
                            {--limit=500 : الحد الأقصى لعدد المواقع المعالجة في كل تشغيل}
                            {--lease-minutes=30 : المدة بالدقائق قبل اعتبار موقع في حالة processing كمتعثر}';

    protected $description = 'استعادة المواقع التي تحتاج إلى معالجة (pending, failed, stale processing)';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        $leaseMinutes = (int) $this->option('lease-minutes');

        if ($limit <= 0) {
            $limit = 500;
        }

        $companies = Company::where('is_active', true)->get(['id']);

        $dispatched = 0;
        $skipped = 0;
        $reclaimed = 0;

        // Global priority: pending (all companies) -> failed (all companies) -> stale (all companies)
        $priorities = [
            Location::STATUS_PENDING,
            Location::STATUS_FAILED,
            Location::STATUS_PROCESSING,
        ];

        foreach ($priorities as $status) {
            if (($dispatched + $skipped) >= $limit) {
                break;
            }

            foreach ($companies as $company) {
                if (($dispatched + $skipped) >= $limit) {
                    break;
                }

                $companyContext = app(CompanyContext::class);
                $companyContext->set($company->id);

                try {
                    $result = $this->processCompanyStatus(
                        $company->id,
                        $status,
                        $limit - ($dispatched + $skipped),
                        $leaseMinutes
                    );

                    $dispatched += $result['dispatched'];
                    $skipped += $result['skipped'];
                    $reclaimed += $result['reclaimed'];
                } finally {
                    $companyContext->clear();
                }
            }
        }

        $this->info(
            sprintf(
                'تم الإرسال: %d، تم التجاوز: %d، تم الاستعادة: %d',
                $dispatched,
                $skipped,
                $reclaimed
            )
        );

        return 0;
    }

    protected function processCompanyStatus(string $companyId, string $status, int $remaining, int $leaseMinutes): array
    {
        $dispatched = 0;
        $skipped = 0;
        $reclaimed = 0;

        $query = Location::where('company_id', $companyId)
            ->where('processing_status', $status);

        if ($status === Location::STATUS_PROCESSING) {
            $query->whereRaw('COALESCE(processing_started_at, updated_at) < ?', [now()->subMinutes($leaseMinutes)]);
        }

        $query->orderBy('created_at')->orderBy('id');

        $query->chunkById(100, function ($locations) use ($companyId, $status, $leaseMinutes, $remaining, &$dispatched, &$skipped, &$reclaimed) {
            foreach ($locations as $location) {
                if (($dispatched + $skipped) >= $remaining) {
                    return false;
                }

                $claimed = DB::transaction(function () use ($location, $companyId, $leaseMinutes) {
                    $current = Location::where('id', $location->id)
                        ->where('company_id', $companyId)
                        ->lockForUpdate()
                        ->first();

                    if (!$current) {
                        return false;
                    }

                    if ($current->processing_status === Location::STATUS_PROCESSED) {
                        return false;
                    }

                    if ($current->processing_status === Location::STATUS_SKIPPED) {
                        return false;
                    }

                    if ($current->processing_status === Location::STATUS_PROCESSING) {
                        $leaseStart = $current->processing_started_at ?? $current->updated_at;
                        if (
                            $leaseStart &&
                            $leaseStart->gt(now()->subMinutes($leaseMinutes))
                        ) {
                            return false;
                        }

                        $reclaimed++;
                    }

                    $current->update([
                        'processing_status' => Location::STATUS_PROCESSING,
                        'processing_attempts' => $current->processing_attempts + 1,
                        'last_processing_error' => null,
                        'processing_skip_reason' => null,
                        'processed_at' => null,
                    ]);

                    return true;
                });

                if (!$claimed) {
                    $skipped++;
                    continue;
                }

                try {
                    ProcessLocationJob::dispatch($location->id, $companyId);
                    $dispatched++;
                } catch (\Throwable $e) {
                    Log::warning(
                        'ProcessPendingLocations: failed to dispatch job',
                        [
                            'location_id' => $location->id,
                            'company_id' => $companyId,
                            'error' => $e->getMessage(),
                        ]
                    );

                    Location::where('id', $location->id)
                        ->where('company_id', $companyId)
                        ->update([
                            'processing_status' => Location::STATUS_PENDING,
                            'processing_attempts' => $location->processing_attempts + 1,
                            'last_processing_error' => 'Dispatch failed: ' . $e->getMessage(),
                            'processed_at' => null,
                        ]);

                    $skipped++;
                }
            }
        });

        return [
            'dispatched' => $dispatched,
            'skipped' => $skipped,
            'reclaimed' => $reclaimed,
        ];
    }
}
