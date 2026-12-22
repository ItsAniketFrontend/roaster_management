import { router, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import people from '@/routes/people';
import {
    PERSON_COLOURS,
    type PeoplePageProps,
    type Person,
} from '@/types/people';

type Props = {
    /** null: closed; 'new': adding; a person: editing */
    person: Person | 'new' | null;
    branches: PeoplePageProps['branches'];
    employmentTypes: PeoplePageProps['employmentTypes'];
    currency: string;
    onClose: () => void;
};

export function PersonDialog({ person, onClose, ...props }: Props) {
    return (
        <Dialog
            open={person !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-lg">
                {person !== null && (
                    <PersonForm
                        key={person === 'new' ? 'new' : person.id}
                        person={person === 'new' ? null : person}
                        onClose={onClose}
                        {...props}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function PersonForm({
    person,
    branches,
    employmentTypes,
    currency,
    onClose,
}: Omit<Props, 'person'> & { person: Person | null }) {
    const form = useForm({
        first_name: person?.firstName ?? '',
        last_name: person?.lastName ?? '',
        email: person?.email ?? '',
        phone: person?.phone ?? '',
        position: person?.position ?? 'Team member',
        colour: person?.colour ?? PERSON_COLOURS[0],
        employment_type: person?.employmentType ?? 'casual',
        hourly_rate: person?.hourlyRate?.toString() ?? '',
        max_hours_per_week: person?.maxHours?.toString() ?? '',
        branch_ids:
            person?.branchIds ??
            (branches.length === 1 ? [branches[0].id] : []),
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (person) {
            form.patch(people.update.url(person.id), options);
        } else {
            form.post(people.store.url(), options);
        }
    };

    const toggleBranch = (id: number, on: boolean) =>
        form.setData(
            'branch_ids',
            on
                ? [...form.data.branch_ids, id]
                : form.data.branch_ids.filter((b) => b !== id),
        );

    const archive = () => {
        if (!person) {
            return;
        }

        router.post(
            person.archived
                ? people.restore.url(person.id)
                : people.archive.url(person.id),
            {},
            { preserveScroll: true, onSuccess: onClose },
        );
    };

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {person ? 'Edit team member' : 'Add team member'}
                </DialogTitle>
                <DialogDescription>
                    {person
                        ? person.name
                        : 'They can be rostered straight away. Send an invite when they need a login.'}
                </DialogDescription>
            </DialogHeader>

            <div className="grid grid-cols-2 gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="first_name">First name</Label>
                    <Input
                        id="first_name"
                        value={form.data.first_name}
                        onChange={(e) =>
                            form.setData('first_name', e.target.value)
                        }
                        required
                        autoComplete="off"
                    />
                    <InputError message={form.errors.first_name} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="last_name">Last name</Label>
                    <Input
                        id="last_name"
                        value={form.data.last_name}
                        onChange={(e) =>
                            form.setData('last_name', e.target.value)
                        }
                        autoComplete="off"
                    />
                    <InputError message={form.errors.last_name} />
                </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="position">Role</Label>
                    <Input
                        id="position"
                        value={form.data.position}
                        onChange={(e) =>
                            form.setData('position', e.target.value)
                        }
                        required
                    />
                    <InputError message={form.errors.position} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="employment_type">Employment</Label>
                    <Select
                        value={form.data.employment_type}
                        onValueChange={(value) =>
                            form.setData('employment_type', value)
                        }
                    >
                        <SelectTrigger id="employment_type">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {employmentTypes.map((type) => (
                                <SelectItem key={type.value} value={type.value}>
                                    {type.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="max_hours_per_week">Max hours a week</Label>
                    <Input
                        id="max_hours_per_week"
                        type="number"
                        inputMode="decimal"
                        min={0}
                        max={80}
                        step={0.5}
                        placeholder="No limit"
                        value={form.data.max_hours_per_week}
                        onChange={(e) =>
                            form.setData('max_hours_per_week', e.target.value)
                        }
                    />
                    <InputError message={form.errors.max_hours_per_week} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="hourly_rate">
                        Hourly rate ({currency})
                    </Label>
                    <Input
                        id="hourly_rate"
                        type="number"
                        inputMode="decimal"
                        min={0}
                        step={0.5}
                        value={form.data.hourly_rate}
                        onChange={(e) =>
                            form.setData('hourly_rate', e.target.value)
                        }
                    />
                    <InputError message={form.errors.hourly_rate} />
                </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="email">Email (optional)</Label>
                    <Input
                        id="email"
                        type="email"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        autoComplete="off"
                    />
                    <InputError message={form.errors.email} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="phone">Phone (optional)</Label>
                    <Input
                        id="phone"
                        type="tel"
                        value={form.data.phone}
                        onChange={(e) => form.setData('phone', e.target.value)}
                        autoComplete="off"
                    />
                    <InputError message={form.errors.phone} />
                </div>
            </div>

            <fieldset className="grid gap-2">
                <legend className="mb-1.5 text-sm font-medium">Works at</legend>
                <div className="flex flex-wrap gap-4">
                    {branches.map((branch) => (
                        <label
                            key={branch.id}
                            className="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                checked={form.data.branch_ids.includes(
                                    branch.id,
                                )}
                                onCheckedChange={(checked) =>
                                    toggleBranch(branch.id, checked === true)
                                }
                            />
                            {branch.name}
                        </label>
                    ))}
                </div>
                <InputError
                    message={
                        form.errors.branch_ids ??
                        (form.errors as Record<string, string>)['branch_ids.0']
                    }
                />
            </fieldset>

            <fieldset>
                <legend className="mb-1.5 text-sm font-medium">
                    Colour on the roster
                </legend>
                <div className="flex flex-wrap gap-2">
                    {PERSON_COLOURS.map((colour) => (
                        <button
                            key={colour}
                            type="button"
                            onClick={() => form.setData('colour', colour)}
                            className={cn(
                                'flex size-8 items-center justify-center rounded-full ring-offset-2 ring-offset-card transition-transform duration-100 active:scale-95',
                                form.data.colour === colour &&
                                    'ring-2 ring-foreground',
                            )}
                            style={{ backgroundColor: colour }}
                            aria-label={`Colour ${colour}`}
                            aria-pressed={form.data.colour === colour}
                        >
                            {form.data.colour === colour && (
                                <Check className="size-4 text-white mix-blend-difference" />
                            )}
                        </button>
                    ))}
                </div>
            </fieldset>

            <DialogFooter className="gap-2 sm:justify-between">
                {person ? (
                    <Button
                        type="button"
                        variant="outline"
                        className={person.archived ? '' : 'text-destructive'}
                        onClick={archive}
                    >
                        {person.archived ? 'Bring back' : 'Archive'}
                    </Button>
                ) : (
                    <span />
                )}
                <div className="flex gap-2">
                    <Button type="button" variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {person ? 'Save changes' : 'Add to team'}
                    </Button>
                </div>
            </DialogFooter>
        </form>
    );
}
