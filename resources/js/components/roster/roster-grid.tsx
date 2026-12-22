import { Plus } from 'lucide-react';
import { memo, useMemo } from 'react';
import { BAND_CLASSES, plural } from '@/lib/roster';
import { cn } from '@/lib/utils';
import type {
    CoverageDay,
    RosterDay,
    RosterEmployee,
    RosterIssue,
    RosterLeave,
    RosterShift,
    RosterTimeOff,
} from '@/types/roster';

type Cell = {
    shifts: (RosterShift & { issue: 'block' | 'warn' | null })[];
    timeOff: RosterTimeOff | null;
    leave: RosterLeave | null;
};

type Props = {
    days: RosterDay[];
    employees: RosterEmployee[];
    shifts: RosterShift[];
    timeOff: RosterTimeOff[];
    leave: RosterLeave[];
    issues: RosterIssue[];
    coverage: CoverageDay[];
    canEdit: boolean;
    onCell: (employeeId: number, date: string) => void;
    onShift: (shift: RosterShift) => void;
};

/**
 * The week grid: sticky day header and people column, coverage row first.
 * Each person's row is memoised on a signature of its cells, so changing one
 * shift re-renders only that row and the coverage row.
 */
export function RosterGrid({
    days,
    employees,
    shifts,
    timeOff,
    leave,
    issues,
    coverage,
    canEdit,
    onCell,
    onShift,
}: Props) {
    const rows = useMemo(() => {
        const flagged = new Map<number, 'block' | 'warn'>();

        for (const issue of issues) {
            if (
                issue.shiftId !== null &&
                flagged.get(issue.shiftId) !== 'block'
            ) {
                flagged.set(issue.shiftId, issue.severity);
            }
        }

        const index = new Map<string, Cell>();
        const cellOf = (employeeId: number, date: string): Cell => {
            const key = `${employeeId}:${date}`;
            let cell = index.get(key);

            if (!cell) {
                cell = { shifts: [], timeOff: null, leave: null };
                index.set(key, cell);
            }

            return cell;
        };

        for (const shift of shifts) {
            cellOf(shift.employeeId, shift.date).shifts.push({
                ...shift,
                issue: flagged.get(shift.id) ?? null,
            });
        }

        for (const off of timeOff) {
            cellOf(off.employeeId, off.date).timeOff = off;
        }

        for (const item of leave) {
            cellOf(item.employeeId, item.date).leave = item;
        }

        return employees.map((employee) => {
            const cells = days.map((day) => {
                const cell = index.get(`${employee.id}:${day.date}`) ?? {
                    shifts: [],
                    timeOff: null,
                    leave: null,
                };
                cell.shifts.sort((a, b) =>
                    (a.start ?? '').localeCompare(b.start ?? ''),
                );

                return cell;
            });

            return {
                employee,
                cells,
                signature: JSON.stringify([employee, cells]),
            };
        });
    }, [days, employees, shifts, timeOff, leave, issues]);

    return (
        <div className="relative max-h-[calc(100svh-15rem)] min-h-72 overflow-auto rounded-xl border bg-card">
            <table className="w-full min-w-max border-separate border-spacing-0 text-sm">
                <thead>
                    <tr>
                        <th
                            scope="col"
                            className="sticky top-0 left-0 z-30 w-36 min-w-36 border-r border-b bg-card px-3 py-2 text-left font-medium text-muted-foreground sm:w-52 sm:min-w-52"
                        >
                            Team member
                        </th>
                        {days.map((day) => (
                            <th
                                key={day.date}
                                scope="col"
                                className={cn(
                                    'sticky top-0 z-20 min-w-32 border-b bg-card px-2 py-2 text-left align-top font-normal',
                                    day.isToday && 'bg-secondary',
                                )}
                            >
                                <span
                                    className={cn(
                                        'block text-muted-foreground',
                                        day.isToday && 'text-primary',
                                    )}
                                >
                                    {day.weekday}{' '}
                                    <b className="text-base text-foreground">
                                        {day.day}
                                    </b>
                                    {day.isToday && (
                                        <span className="sr-only">
                                            {' '}
                                            (today)
                                        </span>
                                    )}
                                </span>
                                <small className="block text-xs text-muted-foreground">
                                    {day.trading}
                                </small>
                                {day.holiday && (
                                    <span className="mt-1 inline-block rounded-sm bg-badge px-1.5 py-0.5 text-xs font-medium text-badge-foreground">
                                        {day.holiday}
                                    </span>
                                )}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    <CoverageRow
                        days={days}
                        coverage={coverage}
                        people={employees.length}
                    />
                    {rows.map((row) => (
                        <RosterRow
                            key={row.employee.id}
                            signature={row.signature}
                            employee={row.employee}
                            cells={row.cells}
                            days={days}
                            canEdit={canEdit}
                            onCell={onCell}
                            onShift={onShift}
                        />
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function CoverageRow({
    days,
    coverage,
    people,
}: {
    days: RosterDay[];
    coverage: CoverageDay[];
    people: number;
}) {
    const byDate = new Map(coverage.map((day) => [day.date, day]));

    return (
        <tr>
            <th
                scope="row"
                className="sticky left-0 z-10 border-r border-b bg-secondary px-3 py-2 text-left align-top font-medium"
            >
                Coverage
                <small className="block text-xs font-normal text-muted-foreground">
                    {plural(people, 'person', 'people')}
                </small>
            </th>
            {days.map((day) => {
                const cover = byDate.get(day.date);
                const short =
                    cover?.periods.filter((period) => period.short > 0) ?? [];

                return (
                    <td
                        key={day.date}
                        className="border-b bg-secondary px-2 py-2 align-top"
                    >
                        {cover?.closed ? (
                            <span className="text-xs text-muted-foreground">
                                Closed
                            </span>
                        ) : short.length === 0 ? (
                            <span className="text-xs text-muted-foreground">
                                Covered
                            </span>
                        ) : (
                            <ul
                                className="flex flex-col gap-1"
                                aria-label={`Short-staffed on ${day.label}`}
                            >
                                {short.map((period) => (
                                    <li
                                        key={period.from}
                                        className="rounded-sm border border-destructive/40 px-1.5 py-1 text-xs leading-tight text-destructive"
                                    >
                                        {period.label}
                                        <br />
                                        {period.short} short
                                    </li>
                                ))}
                            </ul>
                        )}
                    </td>
                );
            })}
        </tr>
    );
}

type RowProps = {
    signature: string;
    employee: RosterEmployee;
    cells: Cell[];
    days: RosterDay[];
    canEdit: boolean;
    onCell: (employeeId: number, date: string) => void;
    onShift: (shift: RosterShift) => void;
};

const RosterRow = memo(
    function RosterRow({
        employee,
        cells,
        days,
        canEdit,
        onCell,
        onShift,
    }: RowProps) {
        const initials = employee.name
            .split(/\s+/)
            .slice(0, 2)
            .map((part) => part[0])
            .join('')
            .toUpperCase();

        return (
            <tr className="group/row">
                <th
                    scope="row"
                    className="sticky left-0 z-10 border-r border-b bg-card px-3 py-2 text-left align-top font-normal"
                >
                    <div className="flex items-start gap-2">
                        <span
                            aria-hidden
                            className="hidden size-8 shrink-0 items-center justify-center rounded-full border-2 bg-secondary text-xs font-semibold sm:flex"
                            style={
                                employee.colour
                                    ? { borderColor: employee.colour }
                                    : undefined
                            }
                        >
                            {initials}
                        </span>
                        <span className="min-w-0">
                            <b className="block truncate font-medium">
                                {employee.name}
                            </b>
                            {employee.position && (
                                <small className="block truncate text-xs text-muted-foreground">
                                    {employee.position}
                                </small>
                            )}
                            <small
                                className={cn(
                                    'block text-xs text-muted-foreground tabular-nums',
                                    employee.overMax &&
                                        'font-medium text-destructive',
                                )}
                            >
                                {employee.hours}
                                {employee.overMax && (
                                    <span className="sr-only">
                                        {' '}
                                        (over the limit)
                                    </span>
                                )}
                            </small>
                        </span>
                    </div>
                </th>
                {cells.map((cell, i) => (
                    <td
                        key={days[i].date}
                        className="h-px border-b p-1 align-top"
                    >
                        <div className="flex h-full min-h-14 flex-col gap-1">
                            {cell.shifts.map((shift) =>
                                shift.editable && canEdit ? (
                                    <button
                                        key={shift.id}
                                        type="button"
                                        onClick={() => onShift(shift)}
                                        className={cn(
                                            'relative w-full rounded-md px-2 py-1.5 text-left text-xs leading-tight transition-[opacity,transform] duration-100 hover:opacity-90 active:scale-[0.98]',
                                            BAND_CLASSES[shift.band],
                                            shift.pending && 'opacity-60',
                                        )}
                                        aria-label={`${employee.name}, ${days[i].label}: ${shift.label}${shift.issue ? ', has an issue' : ''}. Edit`}
                                    >
                                        <ShiftText shift={shift} />
                                    </button>
                                ) : (
                                    <div
                                        key={shift.id}
                                        className={cn(
                                            'relative rounded-md px-2 py-1.5 text-xs leading-tight',
                                            shift.editable
                                                ? BAND_CLASSES[shift.band]
                                                : 'border border-dashed bg-secondary text-muted-foreground',
                                        )}
                                    >
                                        <ShiftText shift={shift} />
                                        {!shift.editable && (
                                            <span className="block font-medium">
                                                at {shift.branchLabel}
                                            </span>
                                        )}
                                    </div>
                                ),
                            )}
                            {cell.timeOff && (
                                <span className="rounded-md bg-shift-unavailable px-2 py-1.5 text-xs text-shift-unavailable-foreground">
                                    {cell.timeOff.label}
                                </span>
                            )}
                            {cell.leave && (
                                <span
                                    className={cn(
                                        'rounded-md px-2 py-1.5 text-xs',
                                        cell.leave.pending
                                            ? 'border border-dashed text-muted-foreground'
                                            : 'bg-secondary text-foreground',
                                    )}
                                >
                                    {cell.leave.label}
                                </span>
                            )}
                            {canEdit && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        onCell(employee.id, days[i].date)
                                    }
                                    aria-label={`Add a shift for ${employee.name} on ${days[i].label}`}
                                    className="flex min-h-7 flex-1 items-center justify-center rounded-md text-muted-foreground opacity-0 transition-opacity duration-100 group-hover/row:opacity-40 hover:bg-secondary hover:opacity-100! focus-visible:opacity-100"
                                >
                                    <Plus className="size-4" />
                                </button>
                            )}
                        </div>
                    </td>
                ))}
            </tr>
        );
    },
    (a, b) =>
        a.signature === b.signature &&
        a.days === b.days &&
        a.canEdit === b.canEdit &&
        a.onCell === b.onCell &&
        a.onShift === b.onShift,
);

function ShiftText({ shift }: { shift: Cell['shifts'][number] }) {
    return (
        <>
            {shift.issue && (
                <span
                    aria-hidden
                    className={cn(
                        'absolute -top-1 -right-1 size-2.5 rounded-full ring-2 ring-card',
                        shift.issue === 'block' ? 'bg-destructive' : 'bg-badge',
                    )}
                />
            )}
            <span className="block font-semibold">{shift.label}</span>
            {shift.kind === 'timed' ? (
                <span className="block opacity-80">
                    {shift.hours}
                    {shift.breakMinutes > 0 &&
                        ` · ${shift.breakMinutes}m break`}
                </span>
            ) : (
                <span className="block opacity-80">All day</span>
            )}
            {shift.note && (
                <span className="block truncate opacity-80">{shift.note}</span>
            )}
        </>
    );
}
