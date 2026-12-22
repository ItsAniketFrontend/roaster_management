<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\AcceptInvitation;
use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The page a new team member opens from their invite link. */
class AcceptInvitationController extends Controller
{
    use PasswordValidationRules;

    public function show(string $token, AcceptInvitation $accept): Response
    {
        $invitation = $accept->find($token);

        if ($invitation === null) {
            return Inertia::render('auth/accept-invitation', ['invitation' => null]);
        }

        $employee = Employee::query()->withoutGlobalScopes()->whereKey($invitation->employee_id)->firstOrFail(['id', 'display_name', 'email']);

        return Inertia::render('auth/accept-invitation', [
            'invitation' => [
                'token' => $token,
                'name' => $employee->display_name,
                'email' => $invitation->email ?? $employee->email,
                'company' => Company::query()->whereKey($invitation->company_id)->value('name'),
            ],
        ]);
    }

    public function store(Request $request, string $token, AcceptInvitation $accept): RedirectResponse
    {
        $invitation = $accept->find($token);
        abort_if($invitation === null, 410, 'This invite link has expired or was already used.');

        $data = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
        ]);

        $user = $accept->handle($invitation, $data['email'], $data['password']);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('/app');
    }
}
