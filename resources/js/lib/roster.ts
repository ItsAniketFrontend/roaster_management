/**
 * Client-side formatting for optimistic updates. Matches app/Rostering/Format.php,
 * so a shift looks the same before and after the server answers.
 */
import type { Band, RosterDay, ShiftTemplate } from '@/types/roster';

/** "08:30" to 510 */
export function toMinutes(clock: string): number {
    const [hours, minutes] = clock.split(':').map(Number);

    return hours * 60 + (minutes || 0);
}

/** 510 to "08:30" (wraps past midnight) */
export function toClock(minutes: number): string {
    const m = ((minutes % 1440) + 1440) % 1440;

    return `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
}

/** 510 to "8:30am", 1320 to "10pm" */
export function formatTime(minutes: number): string {
    const m = ((minutes % 1440) + 1440) % 1440;
    const hour = Math.floor(m / 60);
    const minute = m % 60;
    const hour12 = hour % 12 === 0 ? 12 : hour % 12;

    return `${hour12}${minute > 0 ? `:${String(minute).padStart(2, '0')}` : ''}${hour < 12 ? 'am' : 'pm'}`;
}

export function formatRange(start: string, end: string): string {
    return `${formatTime(toMinutes(start))}–${formatTime(toMinutes(end))}`;
}

/** Length in minutes; an end at or before the start is the next day. */
export function shiftMinutes(start: string, end: string): number {
    const from = toMinutes(start);
    let to = toMinutes(end);

    if (to <= from) {
        to += 1440;
    }

    return to - from;
}

/** 7.5 to "7.5h" */
export function formatHours(hours: number): string {
    return `${Number(hours.toFixed(1))}h`;
}

export function paidHours(
    start: string,
    end: string,
    breakMinutes: number,
): number {
    return Math.max(0, shiftMinutes(start, end) - breakMinutes) / 60;
}

/** Bands as in the prototype: starts before 10am, before 3pm, from 3pm. */
export function bandOf(start: string): Band {
    const minutes = toMinutes(start);

    return minutes < 600 ? 'morning' : minutes < 900 ? 'midday' : 'evening';
}

/** A template's times on a day: the closing template ends relative to that day's close. */
export function templateTimes(
    template: ShiftTemplate,
    day: RosterDay,
): { start: string; end: string } | null {
    if (template.closeOffset !== null) {
        if (day.close === null) {
            return null;
        }

        return {
            start: template.start,
            end: toClock(toMinutes(day.close) + template.closeOffset),
        };
    }

    return template.end === null
        ? null
        : { start: template.start, end: template.end };
}

export const BAND_CLASSES: Record<Band, string> = {
    morning: 'bg-shift-morning text-shift-morning-foreground',
    midday: 'bg-shift-midday text-shift-midday-foreground',
    evening: 'bg-shift-evening text-shift-evening-foreground',
    duty: 'border border-shift-duty-border bg-shift-duty text-shift-duty-foreground',
};

export const BREAK_OPTIONS = [0, 15, 30, 45, 60] as const;

export function formatBreak(minutes: number): string {
    return minutes === 0 ? 'No break' : `${minutes} min break`;
}

export function plural(count: number, word: string, many = `${word}s`): string {
    return `${count} ${count === 1 ? word : many}`;
}
