<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Company;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Support\Facades\Context;

/**
 * The company the current request or job works for (ARCHITECTURE.md, "Multi-tenancy").
 *
 * Kept in Laravel's Context, so it is written to every log line and travels
 * with queued jobs: a job dispatched for a company runs for that company.
 * Setting it also sets the company for role checks (spatie/laravel-permission).
 */
final class CurrentCompany
{
    public const string KEY = 'company_id';

    public static function set(Company|int|null $company): void
    {
        $id = $company instanceof Company ? $company->getKey() : $company;

        if ($id === null) {
            Context::forget(self::KEY);
        } else {
            Context::add(self::KEY, (int) $id);
        }

        setPermissionsTeamId($id);
    }

    public static function id(): ?int
    {
        $id = Context::get(self::KEY);

        return $id === null ? null : (int) $id;
    }

    /**
     * Run a callback for the given company, then put the previous one back.
     *
     * A job dispatched inside the callback is queued for that company, even
     * when the callback returns the pending dispatch (`fn () => Job::dispatch()`).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(Company|int $company, callable $callback): mixed
    {
        $previous = self::id();
        self::set($company);

        try {
            $result = $callback();

            if ($result instanceof PendingDispatch) {
                // A pending dispatch queues its job when released: do it now,
                // while this company is still the current one.
                $result = null;
            }

            return $result;
        } finally {
            self::set($previous);
        }
    }
}
