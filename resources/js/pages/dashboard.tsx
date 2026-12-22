import { Deferred, Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarDays,
    Inbox,
    TriangleAlert,
    Users,
} from 'lucide-react';
import { Skeleton } from '@/components/ui/skeleton';
import { BAND_CLASSES, plural } from '@/lib/roster';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import people from '@/routes/people';
import requests from '@/routes/requests';
import roster from '@/routes/roster';
import type { Band, RosterStatus } from '@/types/roster';

type BranchWeek = {
    id: number;
    name: string;
    week: { start: string; label: string };
    roster: { status: RosterStatus; statusLabel: string };
    summary: { shifts: number; hours: string; wages: string };
    issues: number;
    shortPeriods: number;
    today: { name: string; label: string; band: Band }[];
};

type Props = {
    firstName: string;
    waiting: number;
    people: number;
    branches?: BranchWeek[];
};

const STATUS_CLASSES: Record<RosterStatus, string> = {
    draft: 'border bg-secondary text-muted-foreground',
    published: 'bg-primary text-primary-foreground',
    published_with_changes: BAND_CLASSES.morning,
};

/** The manager's home: what needs attention, this week per branch, and who works today. */
export default function Dashboard({
    firstName,
    waiting,
    people: peopleCount,
    branches,
}: Props) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">Hi {firstName}</h1>

                <div className="grid gap-3 sm:grid-cols-2">
                    <Link
                        href={requests.index()}
                        className="group rounded-xl border bg-card p-4 transition-colors hover:bg-secondary"
                    >
                        <span className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Inbox className="size-4" /> Requests waiting
                        </span>
                        <span className="mt-1 flex items-baseline justify-between">
                            <b
                                className={cn(
                                    'text-3xl font-semibold tabular-nums',
                                    waiting > 0 && 'text-primary',
                                )}
                            >
                                {waiting}
                            </b>
                            <ArrowRight className="size-4 text-muted-foreground transition-transform duration-100 group-hover:translate-x-0.5" />
                        </span>
                    </Link>
                    <Link
                        href={people.index()}
                        className="group rounded-xl border bg-card p-4 transition-colors hover:bg-secondary"
                    >
                        <span className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Users className="size-4" /> Team members
                        </span>
                        <span className="mt-1 flex items-baseline justify-between">
                            <b className="text-3xl font-semibold tabular-nums">
                                {peopleCount}
                            </b>
                            <ArrowRight className="size-4 text-muted-foreground transition-transform duration-100 group-hover:translate-x-0.5" />
                        </span>
                    </Link>
                </div>

                <Deferred data="branches" fallback={<BranchSkeletons />}>
                    <BranchCards branches={branches ?? []} />
                </Deferred>
            </div>
        </>
    );
}

function BranchCards({ branches }: { branches: BranchWeek[] }) {
    if (branches.length === 0) {
        return (
            <div className="rounded-xl border bg-card p-8 text-center">
                <p className="font-medium">No branches to show.</p>
                <p className="mt-1 text-sm text-muted-foreground">
                    Ask your Super admin to add you to a branch.
                </p>
            </div>
        );
    }

    return (
        <div className="grid gap-4 lg:grid-cols-2">
            {branches.map((branch) => (
                <section
                    key={branch.id}
                    className="flex flex-col gap-4 rounded-xl border bg-card p-4"
                    aria-labelledby={`branch-${branch.id}`}
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <h2
                            id={`branch-${branch.id}`}
                            className="text-lg font-semibold"
                        >
                            {branch.name}
                        </h2>
                        <span className="text-sm text-muted-foreground">
                            {branch.week.label}
                        </span>
                        <span
                            className={cn(
                                'ml-auto rounded-full px-2.5 py-1 text-xs font-medium',
                                STATUS_CLASSES[branch.roster.status],
                            )}
                        >
                            {branch.roster.statusLabel}
                        </span>
                    </div>

                    <dl className="grid grid-cols-3 gap-2 text-center">
                        <div className="rounded-lg bg-secondary p-2">
                            <dt className="text-xs text-muted-foreground">
                                Shifts
                            </dt>
                            <dd className="text-xl font-semibold tabular-nums">
                                {branch.summary.shifts}
                            </dd>
                        </div>
                        <div className="rounded-lg bg-secondary p-2">
                            <dt className="text-xs text-muted-foreground">
                                Hours
                            </dt>
                            <dd className="text-xl font-semibold tabular-nums">
                                {branch.summary.hours}
                            </dd>
                        </div>
                        <div className="rounded-lg bg-secondary p-2">
                            <dt className="text-xs text-muted-foreground">
                                Wages
                            </dt>
                            <dd className="text-xl font-semibold tabular-nums">
                                {branch.summary.wages}
                            </dd>
                        </div>
                    </dl>

                    {branch.issues + branch.shortPeriods > 0 ? (
                        <p className="flex items-center gap-2 text-sm text-destructive">
                            <TriangleAlert className="size-4 shrink-0" />
                            {[
                                branch.issues > 0 &&
                                    plural(branch.issues, 'issue'),
                                branch.shortPeriods > 0 &&
                                    plural(
                                        branch.shortPeriods,
                                        'short-staffed period',
                                    ),
                            ]
                                .filter(Boolean)
                                .join(' and ')}{' '}
                            this week
                        </p>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            No issues and every trading hour is covered.
                        </p>
                    )}

                    <div>
                        <h3 className="mb-2 text-sm font-medium">
                            Working today
                        </h3>
                        {branch.today.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No one is rostered today.
                            </p>
                        ) : (
                            <ul className="flex flex-wrap gap-1.5">
                                {branch.today.map((shift, i) => (
                                    <li
                                        key={i}
                                        className={cn(
                                            'rounded-md px-2 py-1 text-xs',
                                            BAND_CLASSES[shift.band],
                                        )}
                                    >
                                        <b className="font-semibold">
                                            {shift.name}
                                        </b>{' '}
                                        · {shift.label}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <Link
                        href={roster.show(branch.id, {
                            query: { week: branch.week.start },
                        })}
                        className="mt-auto flex items-center gap-1.5 self-start text-sm font-medium text-primary hover:underline"
                    >
                        <CalendarDays className="size-4" /> Open the roster
                    </Link>
                </section>
            ))}
        </div>
    );
}

function BranchSkeletons() {
    return (
        <div
            className="grid gap-4 lg:grid-cols-2"
            aria-busy="true"
            aria-label="Loading branches"
        >
            {[0, 1].map((i) => (
                <div
                    key={i}
                    className="flex flex-col gap-4 rounded-xl border bg-card p-4"
                >
                    <Skeleton className="h-6 w-40" />
                    <div className="grid grid-cols-3 gap-2">
                        <Skeleton className="h-14" />
                        <Skeleton className="h-14" />
                        <Skeleton className="h-14" />
                    </div>
                    <Skeleton className="h-4 w-56" />
                    <Skeleton className="h-8 w-full" />
                </div>
            ))}
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
