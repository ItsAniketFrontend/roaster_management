<?php

declare(strict_types=1);

namespace App\Http\Controllers\People;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\People\EmployeeRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The People page: the company's team members, or a branch manager's branches' people. */
class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Employee::class);
        /** @var User $user */
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $archived = $request->query('status') === 'archived';

        $people = $this->visibleTo($user, Employee::query())
            ->where('status', $archived ? EmployeeStatus::Archived->value : EmployeeStatus::Active->value)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('display_name', 'like', "%{$search}%")
                ->orWhere('position', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->with('branches:id,name')
            ->withExists(['invitations as invited' => fn (Builder $q) => $q->whereNull('accepted_at')->where('expires_at', '>', now())])
            ->orderBy('display_name')
            ->paginate(40, ['id', 'user_id', 'first_name', 'last_name', 'display_name', 'email', 'phone', 'position', 'colour', 'employment_type', 'hourly_rate', 'max_hours_per_week', 'status'])
            ->withQueryString();

        return Inertia::render('people/index', [
            'people' => [
                'data' => $people->getCollection()->map(fn (Employee $employee): array => [
                    'id' => $employee->id,
                    'firstName' => $employee->first_name,
                    'lastName' => $employee->last_name,
                    'name' => $employee->display_name,
                    'email' => $employee->email,
                    'phone' => $employee->phone,
                    'position' => $employee->position,
                    'colour' => $employee->colour,
                    'employmentType' => $employee->employment_type->value,
                    'employmentLabel' => $employee->employment_type->label(),
                    'hourlyRate' => $employee->hourly_rate !== null ? (float) $employee->hourly_rate : null,
                    'maxHours' => $employee->max_hours_per_week !== null ? (float) $employee->max_hours_per_week : null,
                    'branchIds' => $employee->branches->pluck('id')->all(),
                    'branches' => $employee->branches->pluck('name')->all(),
                    'account' => $employee->user_id !== null ? 'active' : ((bool) $employee->getAttribute('invited') ? 'invited' : 'none'),
                    'archived' => $employee->status === EmployeeStatus::Archived,
                ])->values()->all(),
                'total' => $people->total(),
                'currentPage' => $people->currentPage(),
                'lastPage' => $people->lastPage(),
                'previous' => $people->previousPageUrl(),
                'next' => $people->nextPageUrl(),
            ],
            'filters' => ['search' => $search, 'status' => $archived ? 'archived' : 'active'],
            'branches' => $this->manageableBranches($user),
            'employmentTypes' => array_map(fn (EmploymentType $type): array => ['value' => $type->value, 'label' => $type->label()], EmploymentType::cases()),
            'currency' => Company::query()->whereKey($user->company_id)->value('currency') ?? 'AUD',
        ]);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $this->authorize('create', Employee::class);

        $employee = DB::transaction(function () use ($request): Employee {
            $employee = Employee::query()->create($request->employee());
            $branchIds = $request->branchIds();
            $employee->branches()->sync(array_fill_keys($branchIds, ['is_primary' => false]));
            $employee->branches()->updateExistingPivot($branchIds[0], ['is_primary' => true]);

            return $employee;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$employee->display_name} added to the team."]);

        return back();
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $this->authorize('update', $employee);

        DB::transaction(function () use ($request, $employee): void {
            $employee->update($request->employee());

            // A branch manager changes only their own branches; the others stay.
            $manageable = $request->manageableBranchIds();
            $kept = $employee->branches()->pluck('branches.id')->reject(fn (int $id): bool => in_array($id, $manageable, true));
            $employee->branches()->sync([...$kept->all(), ...$request->branchIds()]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Changes saved.']);

        return back();
    }

    /** Archived people leave the roster and the lists; their past shifts stay. */
    public function archive(Employee $employee): RedirectResponse
    {
        $this->authorize('delete', $employee);
        $employee->update(['status' => EmployeeStatus::Archived]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$employee->display_name} archived."]);

        return back();
    }

    public function restore(Employee $employee): RedirectResponse
    {
        $this->authorize('delete', $employee);
        $employee->update(['status' => EmployeeStatus::Active]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$employee->display_name} is back on the team."]);

        return back();
    }

    /**
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    private function visibleTo(User $user, Builder $query): Builder
    {
        if ($user->hasRole(Role::CompanyAdmin->value) || $user->is_platform_admin) {
            return $query;
        }

        $managed = $user->managedBranches()->pluck('branches.id');

        return $query->whereHas('branches', fn (Builder $q) => $q->whereIn('branches.id', $managed));
    }

    /** @return list<array{id: int, name: string}> */
    private function manageableBranches(User $user): array
    {
        $query = Branch::query()->orderBy('name');

        if (! $user->hasRole(Role::CompanyAdmin->value) && ! $user->is_platform_admin) {
            $query->whereIn('id', $user->managedBranches()->pluck('branches.id'));
        }

        return array_values($query->get(['id', 'name'])->map(fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name])->all());
    }
}
