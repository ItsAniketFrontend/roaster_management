<?php

declare(strict_types=1);

namespace App\Http\Controllers\People;

use App\Actions\InviteEmployee;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InvitationController extends Controller
{
    /** Make a login link to share; the page shows it once, with a copy button. */
    public function store(Request $request, Employee $employee, InviteEmployee $invite): RedirectResponse
    {
        $this->authorize('invite', $employee);

        Inertia::flash('invitation', [
            'employee' => $employee->display_name,
            'url' => $invite->handle($employee, $request->user()),
            'days' => InviteEmployee::DAYS_VALID,
        ]);

        return back();
    }
}
