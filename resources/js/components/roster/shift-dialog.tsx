import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    BAND_CLASSES,
    BREAK_OPTIONS,
    bandOf,
    formatBreak,
    formatRange,
    templateTimes,
} from '@/lib/roster';
import { cn } from '@/lib/utils';
import type {
    RosterDay,
    RosterEmployee,
    RosterLeave,
    RosterShift,
    RosterTimeOff,
    ShiftTemplate,
    TimeOffKind,
} from '@/types/roster';

export type ShiftInput = {
    employee_id: number;
    date: string;
    kind: 'timed' | 'duty';
    start: string | null;
    end: string | null;
    break_minutes: number;
    duty_label: string | null;
    note: string | null;
    shift_template_id: number | null;
};

export type DialogTarget =
    | {
          mode: 'add';
          employee: RosterEmployee;
          day: RosterDay;
          timeOff: RosterTimeOff | null;
          leave: RosterLeave | null;
      }
    | {
          mode: 'edit';
          employee: RosterEmployee;
          day: RosterDay;
          shift: RosterShift;
      };

type Props = {
    target: DialogTarget | null;
    employees: RosterEmployee[];
    templates: ShiftTemplate[];
    onClose: () => void;
    onSave: (input: ShiftInput, shift: RosterShift | null) => void;
    onDelete: (shift: RosterShift) => void;
    onMarkOff: (employeeId: number, date: string, kind: TimeOffKind) => void;
    onClearOff: (timeOff: RosterTimeOff) => void;
};

/** Add or edit one shift: template quick picks, own times, break, note, duty, day off. */
export function ShiftDialog(props: Props) {
    const { target, onClose } = props;

    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="sm:max-w-lg">
                {/* Keyed so each opening starts from that shift's values. */}
                {target && (
                    <ShiftForm
                        key={
                            target.mode === 'edit'
                                ? `s${target.shift.id}`
                                : `${target.employee.id}:${target.day.date}`
                        }
                        {...props}
                        target={target}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function ShiftForm({
    target,
    employees,
    templates,
    onClose,
    onSave,
    onDelete,
    onMarkOff,
    onClearOff,
}: Props & { target: DialogTarget }) {
    const shift = target.mode === 'edit' ? target.shift : null;
    const [kind, setKind] = useState<'timed' | 'duty'>(shift?.kind ?? 'timed');
    const [start, setStart] = useState(shift?.start ?? '09:00');
    const [end, setEnd] = useState(shift?.end ?? '15:00');
    const [breakMinutes, setBreakMinutes] = useState(shift?.breakMinutes ?? 0);
    const [dutyLabel, setDutyLabel] = useState(shift?.dutyLabel ?? '');
    const [note, setNote] = useState(shift?.note ?? '');
    const [employeeId, setEmployeeId] = useState(target.employee.id);
    const [error, setError] = useState<string | null>(null);
    const { day } = target;

    const save = (input: Partial<ShiftInput> = {}) => {
        const data: ShiftInput = {
            employee_id: employeeId,
            date: day.date,
            kind,
            start: kind === 'timed' ? start : null,
            end: kind === 'timed' ? end : null,
            break_minutes: kind === 'timed' ? breakMinutes : 0,
            duty_label: kind === 'duty' ? dutyLabel.trim() : null,
            note: note.trim() || null,
            shift_template_id: null,
            ...input,
        };

        if (data.kind === 'timed' && (!data.start || !data.end)) {
            return setError('Enter a start and end time.');
        }

        if (data.kind === 'timed' && data.start === data.end) {
            return setError('The shift needs to end after it starts.');
        }

        if (data.kind === 'duty' && !data.duty_label) {
            return setError('Name the duty, for example "Training".');
        }

        onSave(data, shift);
    };

    const offKinds: { kind: TimeOffKind; label: string }[] = [
        { kind: 'day_off', label: 'Day off' },
        { kind: 'unavailable', label: 'Unavailable' },
    ];

    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                save();
            }}
        >
            <DialogHeader>
                <DialogTitle>
                    {shift
                        ? shift.kind === 'duty'
                            ? 'Edit duty'
                            : 'Edit shift'
                        : 'Add shift'}
                </DialogTitle>
                <DialogDescription>
                    {target.employee.name} · {day.label} · Trading {day.trading}
                    {day.holiday && ` · ${day.holiday}`}
                    {target.mode === 'add' &&
                        target.leave &&
                        ` · ${target.leave.label}`}
                </DialogDescription>
            </DialogHeader>

            {!shift && templates.length > 0 && (
                <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    {templates.map((template) => {
                        const times = templateTimes(template, day);

                        if (!times) {
                            return null;
                        }

                        return (
                            <button
                                key={template.id}
                                type="button"
                                onClick={() =>
                                    save({
                                        kind: 'timed',
                                        start: times.start,
                                        end: times.end,
                                        break_minutes: template.breakMinutes,
                                        duty_label: null,
                                        shift_template_id: template.id,
                                    })
                                }
                                className={cn(
                                    'rounded-lg px-3 py-2 text-left text-sm transition-[opacity,transform] duration-100 hover:opacity-90 active:scale-[0.98]',
                                    BAND_CLASSES[bandOf(times.start)],
                                )}
                            >
                                <b className="block">{template.name}</b>
                                <span className="block text-xs">
                                    {formatRange(times.start, times.end)}
                                </span>
                            </button>
                        );
                    })}
                </div>
            )}

            {!shift && (
                <ToggleGroup
                    type="single"
                    variant="outline"
                    value={kind}
                    onValueChange={(value) =>
                        value && setKind(value as 'timed' | 'duty')
                    }
                    className="w-full"
                    aria-label="Shift or all-day duty"
                >
                    <ToggleGroupItem value="timed" className="flex-1">
                        Own times
                    </ToggleGroupItem>
                    <ToggleGroupItem value="duty" className="flex-1">
                        All-day duty
                    </ToggleGroupItem>
                </ToggleGroup>
            )}

            {kind === 'timed' ? (
                <div className="grid grid-cols-3 gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="shift-start">Starts</Label>
                        <Input
                            id="shift-start"
                            type="time"
                            step={900}
                            value={start}
                            onChange={(e) => setStart(e.target.value)}
                            required
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="shift-end">Ends</Label>
                        <Input
                            id="shift-end"
                            type="time"
                            step={900}
                            value={end}
                            onChange={(e) => setEnd(e.target.value)}
                            required
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="shift-break">Break</Label>
                        <Select
                            value={String(breakMinutes)}
                            onValueChange={(value) =>
                                setBreakMinutes(Number(value))
                            }
                        >
                            <SelectTrigger id="shift-break">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {BREAK_OPTIONS.map((minutes) => (
                                    <SelectItem
                                        key={minutes}
                                        value={String(minutes)}
                                    >
                                        {minutes === 0
                                            ? 'None'
                                            : `${minutes} min`}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            ) : (
                <div className="grid gap-1.5">
                    <Label htmlFor="shift-duty">Duty</Label>
                    <Input
                        id="shift-duty"
                        value={dutyLabel}
                        onChange={(e) => setDutyLabel(e.target.value)}
                        placeholder="For example: Training, Manager on duty"
                        maxLength={60}
                    />
                </div>
            )}

            {shift && (
                <div className="grid gap-1.5">
                    <Label htmlFor="shift-who">Who works it</Label>
                    <Select
                        value={String(employeeId)}
                        onValueChange={(value) => setEmployeeId(Number(value))}
                    >
                        <SelectTrigger id="shift-who">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {employees.map((employee) => (
                                <SelectItem
                                    key={employee.id}
                                    value={String(employee.id)}
                                >
                                    {employee.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}

            <div className="grid gap-1.5">
                <Label htmlFor="shift-note">Note (optional)</Label>
                <Input
                    id="shift-note"
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                    placeholder="For example: kitchen, chat section"
                    maxLength={120}
                />
            </div>

            {kind === 'timed' && shift === null && (
                <p className="-mt-2 text-xs text-muted-foreground">
                    {formatBreak(breakMinutes)} · paid time excludes the break.
                </p>
            )}

            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}

            <DialogFooter className="gap-2 sm:justify-between">
                <div className="flex flex-wrap gap-2">
                    {shift ? (
                        <Button
                            type="button"
                            variant="outline"
                            className="text-destructive"
                            onClick={() => onDelete(shift)}
                        >
                            Delete
                        </Button>
                    ) : target.mode === 'add' && target.timeOff ? (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                target.timeOff && onClearOff(target.timeOff)
                            }
                        >
                            Clear {target.timeOff.label.toLowerCase()}
                        </Button>
                    ) : (
                        offKinds.map((off) => (
                            <Button
                                key={off.kind}
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    onMarkOff(
                                        target.employee.id,
                                        day.date,
                                        off.kind,
                                    )
                                }
                            >
                                {off.label}
                            </Button>
                        ))
                    )}
                </div>
                <div className="flex gap-2">
                    <Button type="button" variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit">
                        {shift ? 'Save' : 'Add shift'}
                    </Button>
                </div>
            </DialogFooter>
        </form>
    );
}
