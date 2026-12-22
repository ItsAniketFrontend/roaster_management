<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeApp;

use App\Http\Controllers\Controller;
use App\Http\Presenters\MyShiftsPresenter;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Employee app home: my next shift, this week and next. */
class MyShiftsController extends Controller
{
    public function index(Request $request, MyShiftsPresenter $presenter): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->employee !== null, 403, 'Your login is not linked to a team member yet. Ask your manager.');

        return Inertia::render('app/index', $presenter->present($user->employee));
    }
}
