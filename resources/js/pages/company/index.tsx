import { Head, router, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatRange } from '@/lib/roster';
import company from '@/routes/company';

type Hours = {
    weekday: number;
    label: string;
    closed: boolean;
    opens: string;
    closes: string;
};
type Branch = {
    id: number;
    name: string;
    code: string | null;
    minStaff: number | null;
    hours: Hours[];
};
type Holiday = {
    id: number;
    date: string;
    label: string;
    name: string;
    branch: string;
    closed: boolean;
};
type Template = {
    id: number;
    name: string;
    start: string;
    end: string | null;
    endsAtClose: boolean;
    closeOffset: number;
    breakMinutes: number;
};

type Props = {
    company: {
        name: string;
        currency: string;
        weekStartsOn: number;
        minRestHours: number;
        minStaff: number;
    };
    branches: Branch[];
    holidays: Holiday[];
    templates: Template[];
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

function Card({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children: React.ReactNode;
}) {
    return (
        <section
            className="rounded-xl border bg-card p-4 md:p-5"
            aria-label={title}
        >
            <h2 className="text-lg font-semibold">{title}</h2>
            {description && (
                <p className="mt-0.5 text-sm text-muted-foreground">
                    {description}
                </p>
            )}
            <div className="mt-4">{children}</div>
        </section>
    );
}

/** Company settings for the Super admin: rules, branches and trading hours, holidays, shift templates. */
export default function CompanySettings({
    company: settings,
    branches,
    holidays,
    templates,
}: Props) {
    return (
        <>
            <Head title="Company settings" />
            <div className="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">{settings.name}</h1>
                <RulesCard settings={settings} />
                {branches.map((branch) => (
                    <BranchCard
                        key={branch.id}
                        branch={branch}
                        defaultMinStaff={settings.minStaff}
                    />
                ))}
                <TemplatesCard templates={templates} />
                <HolidaysCard holidays={holidays} branches={branches} />
            </div>
        </>
    );
}

function RulesCard({ settings }: { settings: Props['company'] }) {
    const form = useForm({
        min_rest_hours: String(settings.minRestHours),
        min_staff: String(settings.minStaff),
        week_starts_on: String(settings.weekStartsOn),
    });

    return (
        <Card
            title="Roster rules"
            description="Every roster is checked against these. A branch can set its own minimum staff below."
        >
            <form
                className="grid gap-4 sm:grid-cols-4 sm:items-end"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(company.rules.url(), { preserveScroll: true });
                }}
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="min_rest_hours">
                        Rest between shifts (hours)
                    </Label>
                    <Input
                        id="min_rest_hours"
                        type="number"
                        min={0}
                        max={24}
                        value={form.data.min_rest_hours}
                        onChange={(e) =>
                            form.setData('min_rest_hours', e.target.value)
                        }
                    />
                    <InputError message={form.errors.min_rest_hours} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="min_staff">People on the floor</Label>
                    <Input
                        id="min_staff"
                        type="number"
                        min={1}
                        max={50}
                        value={form.data.min_staff}
                        onChange={(e) =>
                            form.setData('min_staff', e.target.value)
                        }
                    />
                    <InputError message={form.errors.min_staff} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="week_starts_on">Week starts on</Label>
                    <select
                        id="week_starts_on"
                        className={selectClass}
                        value={form.data.week_starts_on}
                        onChange={(e) =>
                            form.setData('week_starts_on', e.target.value)
                        }
                    >
                        <option value="1">Monday</option>
                        <option value="7">Sunday</option>
                    </select>
                </div>
                <Button
                    type="submit"
                    disabled={form.processing || !form.isDirty}
                >
                    Save rules
                </Button>
            </form>
        </Card>
    );
}

function BranchCard({
    branch,
    defaultMinStaff,
}: {
    branch: Branch;
    defaultMinStaff: number;
}) {
    const form = useForm({
        name: branch.name,
        code: branch.code ?? '',
        min_staff: branch.minStaff?.toString() ?? '',
        hours: branch.hours,
    });
    const setDay = (index: number, change: Partial<Hours>) =>
        form.setData(
            'hours',
            form.data.hours.map((day, i) =>
                i === index ? { ...day, ...change } : day,
            ),
        );
    const errors = form.errors as Record<string, string>;

    return (
        <Card
            title={branch.name}
            description="Trading hours decide when the roster needs people on the floor."
        >
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(company.branches.update.url(branch.id), {
                        preserveScroll: true,
                    });
                }}
            >
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor={`name-${branch.id}`}>Name</Label>
                        <Input
                            id={`name-${branch.id}`}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`code-${branch.id}`}>Short code</Label>
                        <Input
                            id={`code-${branch.id}`}
                            value={form.data.code}
                            maxLength={10}
                            placeholder="For example: SR"
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`min-${branch.id}`}>
                            People on the floor
                        </Label>
                        <Input
                            id={`min-${branch.id}`}
                            type="number"
                            min={1}
                            max={50}
                            placeholder={`Company rule (${defaultMinStaff})`}
                            value={form.data.min_staff}
                            onChange={(e) =>
                                form.setData('min_staff', e.target.value)
                            }
                        />
                    </div>
                </div>

                <fieldset>
                    <legend className="mb-2 text-sm font-medium">
                        Trading hours
                    </legend>
                    <div className="grid gap-2">
                        {form.data.hours.map((day, i) => (
                            <div
                                key={day.weekday}
                                className="flex flex-wrap items-center gap-3"
                            >
                                <label className="flex w-24 items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={!day.closed}
                                        onCheckedChange={(checked) =>
                                            setDay(i, {
                                                closed: checked !== true,
                                            })
                                        }
                                        aria-label={`Open on ${day.label}`}
                                    />
                                    {day.label}
                                </label>
                                {day.closed ? (
                                    <span className="text-sm text-muted-foreground">
                                        Closed
                                    </span>
                                ) : (
                                    <>
                                        <Input
                                            type="time"
                                            step={900}
                                            className="w-32"
                                            value={day.opens}
                                            onChange={(e) =>
                                                setDay(i, {
                                                    opens: e.target.value,
                                                })
                                            }
                                            aria-label={`${day.label} opens`}
                                        />
                                        <span className="text-sm text-muted-foreground">
                                            to
                                        </span>
                                        <Input
                                            type="time"
                                            step={900}
                                            className="w-32"
                                            value={day.closes}
                                            onChange={(e) =>
                                                setDay(i, {
                                                    closes: e.target.value,
                                                })
                                            }
                                            aria-label={`${day.label} closes`}
                                        />
                                    </>
                                )}
                                <InputError
                                    message={errors[`hours.${i}.closes`]}
                                />
                            </div>
                        ))}
                    </div>
                </fieldset>

                <div className="flex justify-end">
                    <Button
                        type="submit"
                        disabled={form.processing || !form.isDirty}
                    >
                        Save {branch.name}
                    </Button>
                </div>
            </form>
        </Card>
    );
}

function TemplatesCard({ templates }: { templates: Template[] }) {
    return (
        <Card
            title="Shift templates"
            description="Quick picks in the Add shift dialog. A closing shift can end a set time after the branch closes."
        >
            <div className="grid gap-3">
                {templates.map((template) => (
                    <TemplateRow key={template.id} template={template} />
                ))}
                <TemplateRow template={null} />
            </div>
        </Card>
    );
}

function TemplateRow({ template }: { template: Template | null }) {
    const form = useForm({
        name: template?.name ?? '',
        start: template?.start ?? '09:00',
        ends_at_close: template?.endsAtClose ?? false,
        end: template?.end ?? '15:00',
        close_offset: String(template?.closeOffset ?? 30),
        break_minutes: String(template?.breakMinutes ?? 0),
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (template) {
            form.patch(company.templates.update.url(template.id), {
                preserveScroll: true,
            });
        } else {
            form.post(company.templates.store.url(), {
                preserveScroll: true,
                onSuccess: () => form.reset(),
            });
        }
    };

    return (
        <form
            onSubmit={submit}
            className="grid gap-2 rounded-lg border p-3 sm:grid-cols-[1fr_7rem_9rem_7rem_6rem_auto] sm:items-end"
        >
            <div className="grid gap-1">
                <Label
                    className="text-xs"
                    htmlFor={`t-name-${template?.id ?? 'new'}`}
                >
                    {template ? 'Name' : 'New template'}
                </Label>
                <Input
                    id={`t-name-${template?.id ?? 'new'}`}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    placeholder="For example: Opening"
                    required
                />
                <InputError message={form.errors.name} />
            </div>
            <div className="grid gap-1">
                <Label className="text-xs">Starts</Label>
                <Input
                    type="time"
                    step={900}
                    value={form.data.start}
                    onChange={(e) => form.setData('start', e.target.value)}
                    aria-label="Starts"
                />
            </div>
            <div className="grid gap-1">
                <Label className="text-xs">Ends</Label>
                <select
                    className={selectClass}
                    value={form.data.ends_at_close ? 'close' : 'fixed'}
                    onChange={(e) =>
                        form.setData(
                            'ends_at_close',
                            e.target.value === 'close',
                        )
                    }
                    aria-label="Ends"
                >
                    <option value="fixed">At a set time</option>
                    <option value="close">After closing</option>
                </select>
            </div>
            <div className="grid gap-1">
                {form.data.ends_at_close ? (
                    <>
                        <Label className="text-xs">Minutes after</Label>
                        <Input
                            type="number"
                            min={-240}
                            max={240}
                            step={5}
                            value={form.data.close_offset}
                            onChange={(e) =>
                                form.setData('close_offset', e.target.value)
                            }
                            aria-label="Minutes after closing"
                        />
                    </>
                ) : (
                    <>
                        <Label className="text-xs">At</Label>
                        <Input
                            type="time"
                            step={900}
                            value={form.data.end}
                            onChange={(e) =>
                                form.setData('end', e.target.value)
                            }
                            aria-label="Ends at"
                        />
                    </>
                )}
            </div>
            <div className="grid gap-1">
                <Label className="text-xs">Break (min)</Label>
                <Input
                    type="number"
                    min={0}
                    max={240}
                    step={5}
                    value={form.data.break_minutes}
                    onChange={(e) =>
                        form.setData('break_minutes', e.target.value)
                    }
                    aria-label="Break minutes"
                />
            </div>
            <div className="flex gap-1">
                {template ? (
                    <>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={form.processing || !form.isDirty}
                        >
                            Save
                        </Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label={`Remove ${template.name}`}
                            onClick={() =>
                                router.delete(
                                    company.templates.destroy.url(template.id),
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <Trash2 className="text-destructive" />
                        </Button>
                    </>
                ) : (
                    <Button
                        type="submit"
                        size="sm"
                        variant="outline"
                        disabled={form.processing}
                    >
                        <Plus /> Add
                    </Button>
                )}
            </div>
            {template && !template.endsAtClose && template.end && (
                <p className="text-xs text-muted-foreground sm:col-span-6">
                    {formatRange(template.start, template.end)}
                </p>
            )}
        </form>
    );
}

function HolidaysCard({
    holidays,
    branches,
}: {
    holidays: Holiday[];
    branches: Branch[];
}) {
    const form = useForm({ date: '', name: '', branch_id: '', closed: false });

    return (
        <Card
            title="Public holidays"
            description="Shown on the roster's day header. Mark a day closed if the branch doesn't trade."
        >
            {holidays.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No holidays coming up.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {holidays.map((holiday) => (
                        <li
                            key={holiday.id}
                            className="flex items-center gap-3 px-3 py-2 text-sm"
                        >
                            <span className="w-32 shrink-0 tabular-nums">
                                {holiday.label}
                            </span>
                            <span className="flex-1">
                                <b className="font-medium">{holiday.name}</b>
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {holiday.branch}
                                    {holiday.closed && ' · Closed'}
                                </span>
                            </span>
                            <Button
                                size="icon"
                                variant="ghost"
                                aria-label={`Remove ${holiday.name}`}
                                onClick={() =>
                                    router.delete(
                                        company.holidays.destroy.url(
                                            holiday.id,
                                        ),
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <Trash2 className="text-destructive" />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            <form
                className="mt-4 grid gap-3 sm:grid-cols-[9rem_1fr_10rem_auto_auto] sm:items-end"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(company.holidays.store.url(), {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    });
                }}
            >
                <div className="grid gap-1">
                    <Label className="text-xs" htmlFor="h-date">
                        Date
                    </Label>
                    <Input
                        id="h-date"
                        type="date"
                        value={form.data.date}
                        onChange={(e) => form.setData('date', e.target.value)}
                        required
                    />
                </div>
                <div className="grid gap-1">
                    <Label className="text-xs" htmlFor="h-name">
                        Name
                    </Label>
                    <Input
                        id="h-name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        placeholder="For example: Australia Day"
                        required
                    />
                    <InputError
                        message={form.errors.name ?? form.errors.date}
                    />
                </div>
                <div className="grid gap-1">
                    <Label className="text-xs" htmlFor="h-branch">
                        Where
                    </Label>
                    <select
                        id="h-branch"
                        className={selectClass}
                        value={form.data.branch_id}
                        onChange={(e) =>
                            form.setData('branch_id', e.target.value)
                        }
                    >
                        <option value="">All branches</option>
                        {branches.map((b) => (
                            <option key={b.id} value={b.id}>
                                {b.name}
                            </option>
                        ))}
                    </select>
                </div>
                <label className="flex h-9 items-center gap-2 text-sm">
                    <Checkbox
                        checked={form.data.closed}
                        onCheckedChange={(checked) =>
                            form.setData('closed', checked === true)
                        }
                    />{' '}
                    Closed
                </label>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={form.processing}
                >
                    <Plus /> Add holiday
                </Button>
            </form>
        </Card>
    );
}

CompanySettings.layout = {
    breadcrumbs: [{ title: 'Company settings', href: company.show() }],
};
