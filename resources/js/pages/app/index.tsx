import { Head } from '@inertiajs/react';
import { BAND_CLASSES } from '@/lib/roster';
import { cn } from '@/lib/utils';
import type { Band } from '@/types/roster';

type MyShift = {
    label: string;
    detail: string;
    band: Band;
    note: string | null;
    branch: string | null;
    breakMinutes: number;
};

type Props = {
    me: { name: string; firstName: string };
    hoursThisWeek: string;
    next: (MyShift & { when: string }) | null;
    weeks: {
        title: string;
        label: string;
        published: boolean;
        days: {
            date: string;
            weekday: string;
            day: number;
            isToday: boolean;
            isPast: boolean;
            shifts: MyShift[];
            note: string | null;
        }[];
    }[];
};

/** Employee home: the next shift as a big card, then this week and next. */
export default function MyShifts({ me, hoursThisWeek, next, weeks }: Props) {
    return (
        <>
            <Head title="My shifts" />
            <h1 className="text-2xl font-semibold">Hi {me.firstName}</h1>
            <p className="text-sm text-muted-foreground">
                {hoursThisWeek} rostered this week
            </p>

            {next ? (
                <div
                    className={cn(
                        'mt-4 rounded-2xl p-5',
                        BAND_CLASSES[next.band],
                    )}
                >
                    <p className="text-sm opacity-80">
                        {next.when} · next shift
                    </p>
                    <p className="mt-1 text-3xl font-semibold tracking-tight">
                        {next.label}
                    </p>
                    <p className="mt-1 text-sm opacity-80">
                        {next.detail}
                        {next.branch && ` · ${next.branch}`}
                        {next.note && ` · ${next.note}`}
                    </p>
                </div>
            ) : (
                <div className="mt-4 rounded-2xl border bg-card p-5">
                    <p className="font-medium">No upcoming shifts</p>
                    <p className="text-sm text-muted-foreground">
                        New shifts show here once your manager publishes the
                        roster.
                    </p>
                </div>
            )}

            {weeks.map((week) => (
                <section
                    key={week.title}
                    className="mt-6"
                    aria-labelledby={`week-${week.title}`}
                >
                    <h2
                        id={`week-${week.title}`}
                        className="flex items-baseline justify-between"
                    >
                        <span className="font-semibold">{week.title}</span>
                        <span className="text-sm text-muted-foreground">
                            {week.label}
                        </span>
                    </h2>
                    {!week.published ? (
                        <p className="mt-2 rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                            Not published yet. You'll see it here when it is.
                        </p>
                    ) : (
                        <ul className="mt-2 divide-y rounded-xl border bg-card">
                            {week.days.map((day) => (
                                <li
                                    key={day.date}
                                    className={cn(
                                        'flex min-h-14 items-center gap-3 px-4 py-2.5',
                                        day.isToday && 'bg-secondary',
                                    )}
                                >
                                    <span className="w-10 shrink-0 text-center leading-tight">
                                        <b
                                            className={cn(
                                                'block text-lg',
                                                day.isToday && 'text-primary',
                                                day.isPast &&
                                                    'text-muted-foreground',
                                            )}
                                        >
                                            {day.day}
                                        </b>
                                        <small className="text-xs text-muted-foreground">
                                            {day.isToday
                                                ? 'Today'
                                                : day.weekday}
                                        </small>
                                    </span>
                                    <span className="flex flex-1 flex-wrap gap-1.5">
                                        {day.shifts.length > 0 ? (
                                            day.shifts.map((shift, i) => (
                                                <span
                                                    key={i}
                                                    className={cn(
                                                        'rounded-md px-2.5 py-1 text-sm font-medium',
                                                        // Past days stay readable: neutral, not faded.
                                                        day.isPast
                                                            ? 'bg-secondary text-muted-foreground'
                                                            : BAND_CLASSES[
                                                                  shift.band
                                                              ],
                                                    )}
                                                >
                                                    {shift.label}
                                                    {shift.branch && (
                                                        <span className="font-normal opacity-80">
                                                            {' '}
                                                            · {shift.branch}
                                                        </span>
                                                    )}
                                                </span>
                                            ))
                                        ) : (
                                            <span className="text-sm text-muted-foreground">
                                                {day.note ?? 'Day off'}
                                            </span>
                                        )}
                                        {day.shifts.length > 0 && day.note && (
                                            <span className="text-sm text-muted-foreground">
                                                {day.note}
                                            </span>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            ))}
        </>
    );
}
