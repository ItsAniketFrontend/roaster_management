<?php

declare(strict_types=1);

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Holiday;
use App\Models\ShiftTemplate;
use App\Models\TradingHour;
use App\Rostering\Format;
use App\Rostering\Week;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Company settings for the Super admin: roster rules, branches with their
 * trading hours, public holidays and shift templates. Rosters read these
 * live, so a change shows on the next load.
 */
class CompanySettingsController extends Controller
{
    private const array WEEKDAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    public function show(Request $request): Response
    {
        $company = $this->company($request);
        $this->authorize('update', $company);
        $timezone = Branch::query()->value('timezone') ?? 'UTC';
        $from = CarbonImmutable::parse(Week::today($timezone))->subDays(7)->toDateString();
        $branches = Branch::query()->orderBy('name')->with('tradingHours')->get();

        return Inertia::render('company/index', [
            'company' => [
                'name' => $company->name,
                'currency' => $company->currency,
                'weekStartsOn' => $company->week_starts_on,
                'minRestHours' => (int) $company->setting('min_rest_hours'),
                'minStaff' => (int) $company->setting('min_staff'),
            ],
            'branches' => $branches->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code,
                'minStaff' => $branch->min_staff,
                'hours' => array_map(function (int $weekday) use ($branch): array {
                    $row = $branch->tradingHours->firstWhere('weekday', $weekday);

                    return [
                        'weekday' => $weekday,
                        'label' => self::WEEKDAYS[$weekday],
                        'closed' => $row === null || $row->is_closed,
                        'opens' => $row?->opens_at !== null ? substr($row->opens_at, 0, 5) : '09:00',
                        'closes' => $row?->closes_at !== null ? substr($row->closes_at, 0, 5) : '22:00',
                    ];
                }, array_keys(self::WEEKDAYS)),
            ])->values()->all(),
            'holidays' => Holiday::query()
                ->where('date', '>=', $from)
                ->orderBy('date')
                ->limit(100)
                ->with('branch:id,name')
                ->get()
                ->map(fn (Holiday $holiday): array => [
                    'id' => $holiday->id,
                    'date' => $holiday->date->toDateString(),
                    'label' => Format::day($holiday->date->toDateString()).' '.$holiday->date->year,
                    'name' => $holiday->name,
                    'branch' => $holiday->branch->name ?? 'All branches',
                    'closed' => $holiday->is_closed,
                ])->values()->all(),
            'templates' => ShiftTemplate::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn (ShiftTemplate $t): array => [
                'id' => $t->id,
                'name' => $t->name,
                'start' => substr($t->starts_at, 0, 5),
                'end' => $t->ends_at !== null ? substr($t->ends_at, 0, 5) : null,
                'endsAtClose' => $t->ends_relative_to_close,
                'closeOffset' => $t->close_offset_minutes,
                'breakMinutes' => $t->break_minutes,
            ])->values()->all(),
        ]);
    }

    public function updateRules(Request $request): RedirectResponse
    {
        $company = $this->company($request);
        $this->authorize('update', $company);
        $data = $request->validate([
            'min_rest_hours' => ['required', 'integer', 'min:0', 'max:24'],
            'min_staff' => ['required', 'integer', 'min:1', 'max:50'],
            'week_starts_on' => ['required', 'integer', Rule::in([1, 7])],
        ]);

        $company->update([
            'week_starts_on' => (int) $data['week_starts_on'],
            'settings' => [...($company->settings ?? []), 'min_rest_hours' => (int) $data['min_rest_hours'], 'min_staff' => (int) $data['min_staff']],
        ]);

        return $this->saved('Rules saved. Rosters check against them from now on.');
    }

    /** Name, code, own minimum staff and the 7 trading-hours rows of one branch. */
    public function updateBranch(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorize('update', $branch);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'code' => ['nullable', 'string', 'max:10'],
            'min_staff' => ['nullable', 'integer', 'min:1', 'max:50'],
            'hours' => ['required', 'array', 'size:7'],
            'hours.*.weekday' => ['required', 'integer', 'between:1,7', 'distinct'],
            'hours.*.closed' => ['required', 'boolean'],
            'hours.*.opens' => ['required_if:hours.*.closed,false', 'nullable', 'date_format:H:i'],
            'hours.*.closes' => ['required_if:hours.*.closed,false', 'nullable', 'date_format:H:i'],
        ]);

        $hours = $this->hours($request);

        foreach ($hours as $i => $day) {
            if (! $day['closed'] && $day['closes'] <= $day['opens']) {
                throw ValidationException::withMessages(["hours.{$i}.closes" => self::WEEKDAYS[$day['weekday']].': closing time must be after opening time.']);
            }
        }

        DB::transaction(function () use ($branch, $data, $hours): void {
            $branch->update(['name' => $data['name'], 'code' => $data['code'] ?: null, 'min_staff' => $data['min_staff'] ?? null]);

            foreach ($hours as $day) {
                TradingHour::query()->updateOrCreate(
                    ['branch_id' => $branch->id, 'weekday' => $day['weekday']],
                    ['is_closed' => $day['closed'], 'opens_at' => $day['closed'] ? null : $day['opens'], 'closes_at' => $day['closed'] ? null : $day['closes']],
                );
            }
        });

        return $this->saved("{$branch->name} saved.");
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $this->authorize('create', Holiday::class);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:60'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $this->company($request)->id)],
            'closed' => ['boolean'],
        ]);

        Holiday::query()->create([
            'date' => $data['date'],
            'name' => $data['name'],
            'branch_id' => $data['branch_id'] ?? null,
            'is_closed' => (bool) ($data['closed'] ?? false),
        ]);

        return $this->saved('Holiday added.');
    }

    public function destroyHoliday(Holiday $holiday): RedirectResponse
    {
        $this->authorize('delete', $holiday);
        $holiday->delete();

        return $this->saved('Holiday removed.');
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $this->authorize('create', ShiftTemplate::class);
        ShiftTemplate::query()->create([...$this->template($request), 'sort_order' => (int) ShiftTemplate::query()->max('sort_order') + 1]);

        return $this->saved('Shift template added.');
    }

    public function updateTemplate(Request $request, ShiftTemplate $template): RedirectResponse
    {
        $this->authorize('update', $template);
        $template->update($this->template($request));

        return $this->saved('Shift template saved.');
    }

    public function destroyTemplate(ShiftTemplate $template): RedirectResponse
    {
        $this->authorize('delete', $template);
        $template->delete();

        return $this->saved('Shift template removed.');
    }

    /**
     * The validated trading-hours rows; a closed day has no times.
     *
     * @return list<array{weekday: 1|2|3|4|5|6|7, closed: bool, opens: string, closes: string}>
     */
    private function hours(Request $request): array
    {
        $rows = [];

        foreach ($request->array('hours') as $day) {
            $day = is_array($day) ? $day : [];
            $weekday = max(1, min(7, intval($day['weekday'] ?? 1)));

            $rows[] = [
                'weekday' => $weekday,
                'closed' => filter_var($day['closed'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'opens' => is_string($day['opens'] ?? null) ? $day['opens'] : '',
                'closes' => is_string($day['closes'] ?? null) ? $day['closes'] : '',
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function template(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'start' => ['required', 'date_format:H:i'],
            'ends_at_close' => ['required', 'boolean'],
            'end' => ['required_if:ends_at_close,false', 'nullable', 'date_format:H:i'],
            'close_offset' => ['nullable', 'integer', 'min:-240', 'max:240'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ]);
        $atClose = filter_var($data['ends_at_close'], FILTER_VALIDATE_BOOLEAN);

        return [
            'name' => $data['name'],
            'starts_at' => $data['start'],
            'ends_relative_to_close' => $atClose,
            'ends_at' => $atClose ? null : $data['end'],
            'close_offset_minutes' => $atClose ? (int) ($data['close_offset'] ?? 0) : 0,
            'break_minutes' => (int) $data['break_minutes'],
        ];
    }

    private function company(Request $request): Company
    {
        return Company::query()->whereKey($this->currentUser($request)->company_id)->firstOrFail();
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
