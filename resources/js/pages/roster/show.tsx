import { Head, Link, router, usePoll } from '@inertiajs/react';
import type { Errors } from '@inertiajs/core';
import {
    ChevronLeft,
    ChevronRight,
    CopyIcon,
    Eraser,
    Send,
    TriangleAlert,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog, type Confirmation } from '@/components/confirm-dialog';
import { RosterGrid } from '@/components/roster/roster-grid';
import {
    ShiftDialog,
    type DialogTarget,
    type ShiftInput,
} from '@/components/roster/shift-dialog';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    BAND_CLASSES,
    bandOf,
    formatHours,
    formatRange,
    paidHours,
    plural,
} from '@/lib/roster';
import { cn } from '@/lib/utils';
import roster from '@/routes/roster';
import shifts from '@/routes/shifts';
import timeOffRoutes from '@/routes/time-off';
import {
    GRID_PROPS,
    type RosterPageProps,
    type RosterShift,
    type RosterStatus,
    type TimeOffKind,
} from '@/types/roster';

const STATUS_CLASSES: Record<RosterStatus, string> = {
    draft: 'border bg-secondary text-muted-foreground',
    published: 'bg-primary text-primary-foreground',
    published_with_changes: BAND_CLASSES.morning,
};

let temporaryId = -1;

export default function RosterShow(props: RosterPageProps) {
    const {
        branch,
        branches,
        week,
        days,
        employees,
        issues,
        coverage,
        summary,
        can,
    } = props;
    const [target, setTarget] = useState<DialogTarget | null>(null);
    const [confirmation, setConfirmation] = useState<Confirmation | null>(null);
    const [navigating, setNavigating] = useState(false);
    const latest = useRef(props);
    latest.current = props;

    // Other managers' changes: poll the roster's revision (one small query) and
    // reload the grid only when it moved past the one the grid was built from.
    const gridRevision = useRef(props.roster.revision);
    useEffect(() => {
        gridRevision.current = latest.current.roster.revision;
    }, [props.shifts]);
    usePoll(
        20_000,
        {
            only: ['roster'],
            onSuccess: (page) => {
                const revision = (page.props as unknown as RosterPageProps)
                    .roster.revision;

                if (
                    revision !== gridRevision.current &&
                    !router.hasPendingOptimistic()
                ) {
                    router.reload({ only: [...GRID_PROPS] });
                }
            },
        },
        { background: 'pause' },
    );

    const weekUrl = (start: string, branchId = branch.id) =>
        roster.show(branchId, { query: { week: start } });

    const visit = {
        preserveScroll: true,
        only: [...GRID_PROPS],
        onError: (errors: Errors) => {
            toast.error(
                Object.values(errors)[0] ?? 'That change could not be saved.',
            );
        },
        onHttpException: () => {
            toast.error(
                'That change could not be saved. Reload the page and try again.',
            );

            return false;
        },
        onNetworkError: () => {
            toast.error("You're offline. The change wasn't saved.");

            return false;
        },
    };

    const save = (input: ShiftInput, shift: RosterShift | null) => {
        setTarget(null);
        const optimistic = (current: Record<string, unknown>) => {
            const { shifts: list } = current as unknown as RosterPageProps;
            const next: RosterShift = {
                id: shift?.id ?? temporaryId--,
                employeeId: input.employee_id,
                branchId: branch.id,
                branchLabel: branch.code ?? branch.name,
                date: input.date,
                kind: input.kind,
                start: input.start,
                end: input.end,
                label:
                    input.kind === 'timed' && input.start && input.end
                        ? formatRange(input.start, input.end)
                        : (input.duty_label ?? 'Duty'),
                hours:
                    input.start && input.end
                        ? formatHours(
                              paidHours(
                                  input.start,
                                  input.end,
                                  input.break_minutes,
                              ),
                          )
                        : null,
                breakMinutes: input.break_minutes,
                dutyLabel: input.duty_label,
                note: input.note,
                band:
                    input.kind === 'duty' || !input.start
                        ? 'duty'
                        : bandOf(input.start),
                editable: true,
                pending: true,
            };

            return {
                shifts: shift
                    ? list.map((s) => (s.id === shift.id ? next : s))
                    : [...list, next],
            };
        };

        if (shift) {
            router.patch(
                shifts.update.url({ branch: branch.id, shift: shift.id }),
                input,
                { ...visit, optimistic },
            );
        } else {
            router.post(shifts.store.url(branch.id), input, {
                ...visit,
                optimistic,
            });
        }
    };

    const remove = (shift: RosterShift) => {
        setTarget(null);
        router.delete(
            shifts.destroy.url({ branch: branch.id, shift: shift.id }),
            {
                ...visit,
                optimistic: (current) => ({
                    shifts: (
                        current as unknown as RosterPageProps
                    ).shifts.filter((s) => s.id !== shift.id),
                }),
            },
        );
    };

    const markOff = (employeeId: number, date: string, kind: TimeOffKind) => {
        setTarget(null);
        router.post(
            timeOffRoutes.store.url(branch.id),
            { employee_id: employeeId, date, kind },
            {
                ...visit,
                optimistic: (current) => ({
                    timeOff: [
                        ...(current as unknown as RosterPageProps).timeOff,
                        {
                            id: temporaryId--,
                            employeeId,
                            date,
                            kind,
                            label:
                                kind === 'day_off' ? 'Day off' : 'Unavailable',
                        },
                    ],
                }),
            },
        );
    };

    const clearOff = (off: { id: number }) => {
        setTarget(null);
        router.delete(
            timeOffRoutes.destroy.url({ branch: branch.id, timeOff: off.id }),
            {
                ...visit,
                optimistic: (current) => ({
                    timeOff: (
                        current as unknown as RosterPageProps
                    ).timeOff.filter((t) => t.id !== off.id),
                }),
            },
        );
    };

    const weekAction = (url: string) =>
        router.post(url, { week: week.start }, visit);

    // Stable for the memoised rows: read the latest props through the ref.
    const openCell = useCallback((employeeId: number, date: string) => {
        const {
            employees: people,
            days: week,
            timeOff,
            leave,
        } = latest.current;
        const employee = people.find((e) => e.id === employeeId);
        const day = week.find((d) => d.date === date);

        if (employee && day) {
            setTarget({
                mode: 'add',
                employee,
                day,
                timeOff:
                    timeOff.find(
                        (t) => t.employeeId === employeeId && t.date === date,
                    ) ?? null,
                leave:
                    leave.find(
                        (l) => l.employeeId === employeeId && l.date === date,
                    ) ?? null,
            });
        }
    }, []);

    const openShift = useCallback((shift: RosterShift) => {
        if (shift.pending) {
            return;
        }

        const { employees: people, days: week } = latest.current;
        const employee = people.find((e) => e.id === shift.employeeId);
        const day = week.find((d) => d.date === shift.date);

        if (employee && day) {
            setTarget({ mode: 'edit', employee, day, shift });
        }
    }, []);

    const shortPeriods = coverage.reduce(
        (n, day) => n + day.periods.filter((p) => p.short > 0).length,
        0,
    );
    const published = props.roster.status === 'published';

    const publish = () => {
        const go = () => weekAction(roster.publish.url(branch.id));

        if (issues.length > 0 || shortPeriods > 0) {
            setConfirmation({
                title: 'Publish with open items?',
                description: `This week still has ${plural(issues.length, 'issue')} and ${plural(shortPeriods, 'short-staffed period')}. Team members will see the roster as it is.`,
                action: 'Publish anyway',
                onConfirm: go,
            });
        } else {
            go();
        }
    };

    const clearWeek = () => {
        if (summary.shifts === 0) {
            toast.info('This week is already empty.');

            return;
        }

        setConfirmation({
            title: 'Clear this week?',
            description: `This removes all ${plural(summary.shifts, 'shift')} at ${branch.name} from ${week.label}.`,
            action: 'Clear week',
            destructive: true,
            onConfirm: () => weekAction(roster.clear.url(branch.id)),
        });
    };

    useEffect(
        () =>
            router.on('start', (event) => {
                if (
                    event.detail.visit.method === 'get' &&
                    !event.detail.visit.only.length
                ) {
                    setNavigating(true);
                }
            }),
        [],
    );
    useEffect(() => router.on('finish', () => setNavigating(false)), []);

    return (
        <>
            <Head title={`Roster · ${branch.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
                    <div className="flex items-center gap-1">
                        <Button variant="outline" size="icon" asChild>
                            <Link
                                href={weekUrl(week.previous)}
                                preserveScroll
                                aria-label="Previous week"
                                prefetch
                            >
                                <ChevronLeft />
                            </Link>
                        </Button>
                        <h1 className="min-w-40 px-2 text-center text-lg font-semibold tabular-nums">
                            {week.label}
                        </h1>
                        <Button variant="outline" size="icon" asChild>
                            <Link
                                href={weekUrl(week.next)}
                                preserveScroll
                                aria-label="Next week"
                                prefetch
                            >
                                <ChevronRight />
                            </Link>
                        </Button>
                        <Button variant="ghost" size="sm" asChild>
                            <Link href={weekUrl(week.today)}>This week</Link>
                        </Button>
                    </div>
                    <span
                        className={cn(
                            'rounded-full px-2.5 py-1 text-xs font-medium',
                            STATUS_CLASSES[props.roster.status],
                        )}
                        aria-live="polite"
                    >
                        {props.roster.statusLabel}
                    </span>
                    {branches.length > 1 && (
                        <Select
                            value={String(branch.id)}
                            onValueChange={(id) =>
                                router.visit(weekUrl(week.start, Number(id)))
                            }
                        >
                            <SelectTrigger
                                className="ml-auto w-44"
                                aria-label="Branch"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {branches.map((b) => (
                                    <SelectItem key={b.id} value={String(b.id)}>
                                        {b.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <p className="mr-auto text-sm text-muted-foreground tabular-nums">
                        {plural(summary.shifts, 'shift')} · {summary.hours} ·{' '}
                        {summary.wages}
                    </p>
                    {can.edit && (
                        <>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    weekAction(
                                        roster.copyPrevious.url(branch.id),
                                    )
                                }
                            >
                                <CopyIcon /> Copy last week
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={clearWeek}
                            >
                                <Eraser /> Clear week
                            </Button>
                        </>
                    )}
                    {can.publish && (
                        <Button size="sm" onClick={publish}>
                            <Send />{' '}
                            {published ? 'Re-send roster' : 'Publish roster'}
                        </Button>
                    )}
                </div>

                {issues.length > 0 && (
                    <section
                        aria-label="Issues"
                        className="flex flex-wrap items-center gap-2 rounded-xl border border-destructive/30 bg-card p-3 text-sm"
                    >
                        <b
                            className="flex items-center gap-1.5 text-destructive"
                            aria-live="polite"
                        >
                            <TriangleAlert className="size-4" />{' '}
                            {plural(issues.length, 'issue')} to resolve
                        </b>
                        {issues.map((issue, i) => {
                            const shift =
                                issue.shiftId !== null
                                    ? props.shifts.find(
                                          (s) => s.id === issue.shiftId,
                                      )
                                    : undefined;
                            const content = (
                                <>
                                    <em className="font-medium text-destructive not-italic">
                                        {issue.label}
                                    </em>{' '}
                                    · {issue.message}
                                </>
                            );

                            return shift && can.edit ? (
                                <button
                                    key={i}
                                    type="button"
                                    onClick={() => openShift(shift)}
                                    className="rounded-md bg-secondary px-2 py-1 text-left hover:bg-accent"
                                >
                                    {content}
                                </button>
                            ) : (
                                <span
                                    key={i}
                                    className="rounded-md bg-secondary px-2 py-1"
                                >
                                    {content}
                                </span>
                            );
                        })}
                    </section>
                )}

                {employees.length === 0 ? (
                    <div className="rounded-xl border bg-card p-8 text-center">
                        <p className="font-medium">
                            No one works at {branch.name} yet.
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Add team members and assign them to this branch to
                            start the roster.
                        </p>
                    </div>
                ) : (
                    <div
                        className={cn(
                            'transition-opacity duration-150',
                            navigating && 'opacity-60',
                        )}
                        aria-busy={navigating}
                    >
                        <RosterGrid
                            days={days}
                            employees={employees}
                            shifts={props.shifts}
                            timeOff={props.timeOff}
                            leave={props.leave}
                            issues={issues}
                            coverage={coverage}
                            canEdit={can.edit}
                            onCell={openCell}
                            onShift={openShift}
                        />
                    </div>
                )}

                {can.edit && employees.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        Click an empty part of a day to add a shift, or click a
                        shift to change it. Needs {props.minStaff} on the floor
                        during trading hours.
                    </p>
                )}
            </div>

            <ShiftDialog
                target={target}
                employees={employees}
                templates={props.templates}
                onClose={() => setTarget(null)}
                onSave={save}
                onDelete={remove}
                onMarkOff={markOff}
                onClearOff={clearOff}
            />
            <ConfirmDialog
                confirmation={confirmation}
                onClose={() => setConfirmation(null)}
            />
        </>
    );
}

RosterShow.layout = {
    breadcrumbs: [{ title: 'Roster', href: roster.index() }],
};
