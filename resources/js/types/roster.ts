/** Props of the roster week page (app/Http/Presenters/RosterWeekPresenter.php). */

export type Band = 'morning' | 'midday' | 'evening' | 'duty';

export type RosterDay = {
    date: string;
    weekday: string;
    day: number;
    label: string;
    /** "9am–10pm", or "Closed" */
    trading: string;
    /** Closing time "22:00", null when closed */
    close: string | null;
    holiday: string | null;
    isToday: boolean;
};

export type RosterEmployee = {
    id: number;
    name: string;
    position: string | null;
    colour: string | null;
    hours: string;
    overMax: boolean;
};

export type RosterShift = {
    id: number;
    employeeId: number;
    branchId: number;
    branchLabel: string;
    date: string;
    kind: 'timed' | 'duty';
    start: string | null;
    end: string | null;
    label: string;
    hours: string | null;
    breakMinutes: number;
    dutyLabel: string | null;
    note: string | null;
    band: Band;
    /** False for the person's shifts at another branch: shown, read-only. */
    editable: boolean;
    /** Set on a shift shown before the server has saved it. */
    pending?: boolean;
};

export type TimeOffKind = 'day_off' | 'unavailable';

export type RosterTimeOff = {
    id: number;
    employeeId: number;
    date: string;
    kind: TimeOffKind;
    label: string;
};

export type RosterLeave = {
    employeeId: number;
    date: string;
    label: string;
    pending: boolean;
};

export type RosterIssue = {
    code: string;
    severity: 'block' | 'warn';
    label: string;
    message: string;
    shiftId: number | null;
    employeeId: number | null;
    date: string | null;
};

export type CoverageDay = {
    date: string;
    closed: boolean;
    periods: { from: string; to: string; label: string; short: number }[];
};

export type ShiftTemplate = {
    id: number;
    name: string;
    start: string;
    end: string | null;
    /** Minutes after closing time, when the template ends relative to close. */
    closeOffset: number | null;
    breakMinutes: number;
};

export type RosterStatus = 'draft' | 'published' | 'published_with_changes';

export type RosterPageProps = {
    branch: { id: number; name: string; code: string | null; timezone: string };
    branches: { id: number; name: string }[];
    week: {
        start: string;
        previous: string;
        next: string;
        label: string;
        today: string;
    };
    roster: {
        id: number | null;
        status: RosterStatus;
        statusLabel: string;
        version: number;
        revision: number;
    };
    can: { edit: boolean; publish: boolean };
    days: RosterDay[];
    employees: RosterEmployee[];
    shifts: RosterShift[];
    timeOff: RosterTimeOff[];
    leave: RosterLeave[];
    issues: RosterIssue[];
    coverage: CoverageDay[];
    templates: ShiftTemplate[];
    summary: { shifts: number; hours: string; wages: string };
    minStaff: number;
};

/** The props that change when a shift changes; reloaded with `only` after each edit. */
export const GRID_PROPS = [
    'roster',
    'days',
    'employees',
    'shifts',
    'timeOff',
    'leave',
    'issues',
    'coverage',
    'summary',
] as const;
