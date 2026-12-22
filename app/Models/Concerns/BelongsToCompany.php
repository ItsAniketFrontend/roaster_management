<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\CompanyMismatch;
use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every company-owned model (CLAUDE.md, "Rules for changes"):
 * - queries see only the current company's rows (CompanyScope);
 * - new rows get the current company's id;
 * - a row can't be created for another company or moved between companies.
 *
 * With no current company (tests, seeders, console) a row needs an explicit
 * `company_id`, and queries return nothing until one is set with
 * CurrentCompany::set() or CurrentCompany::run().
 *
 * @property int $company_id
 * @property-read Company $company
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model): void {
            $current = CurrentCompany::id();

            if ($model->getAttribute('company_id') === null) {
                $model->setAttribute('company_id', $current ?? throw new CompanyMismatch(
                    sprintf('Cannot create %s without a company.', $model::class),
                ));

                return;
            }

            if ($current !== null && (int) $model->getAttribute('company_id') !== $current) {
                throw new CompanyMismatch(sprintf('Cannot create %s for another company.', $model::class));
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('company_id')) {
                throw new CompanyMismatch(sprintf('Cannot move %s to another company.', $model::class));
            }
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
