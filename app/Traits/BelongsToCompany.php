<?php

namespace App\Traits;

use App\Company\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;


trait BelongsToCompany
{
    protected static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            $companyId = app(CompanyContext::class)->id();

            if ($companyId === null) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where(
                $builder->getModel()->qualifyColumn('company_id'),
                $companyId
            );
        });

        static::creating(function (Model $model) {
            $companyId = app(CompanyContext::class)->id();

            if ($companyId === null) {
                throw new \RuntimeException(
                    'Cannot create a record without a company context.'
                );
            }

            $model->company_id = $companyId;
        });
    }
}
