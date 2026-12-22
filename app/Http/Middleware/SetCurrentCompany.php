<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the current company from the signed-in user, before route model
 * binding, so `{branch}` in a URL only ever finds the user's own company's
 * branch. Guests and users without a company get none, so company data
 * queries return nothing for them.
 */
class SetCurrentCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        CurrentCompany::set($request->user()?->company_id);

        return $next($request);
    }
}
