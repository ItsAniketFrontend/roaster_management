import { Head, Link, router } from '@inertiajs/react';
import { Copy, Link2, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { PersonDialog } from '@/components/people/person-dialog';
import { Badge } from '@/components/ui/badge';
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
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { plural } from '@/lib/roster';
import people from '@/routes/people';
import type { PeoplePageProps, Person } from '@/types/people';

type Invitation = { employee: string; url: string; days: number };

const ACCOUNT_LABELS: Record<Person['account'], string> = {
    active: 'Has a login',
    invited: 'Invited',
    none: 'No login',
};

export default function PeopleIndex({
    people: page,
    filters,
    branches,
    employmentTypes,
    currency,
}: PeoplePageProps) {
    const [editing, setEditing] = useState<Person | 'new' | null>(null);
    const [search, setSearch] = useState(filters.search);
    const [invitation, setInvitation] = useState<Invitation | null>(null);
    const first = useRef(true);

    // Debounced search (200ms), keeping the page state and history tidy.
    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const timer = setTimeout(() => {
            router.get(
                people.index.url(),
                {
                    search: search || undefined,
                    status:
                        filters.status === 'archived' ? 'archived' : undefined,
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    only: ['people', 'filters'],
                },
            );
        }, 200);

        return () => clearTimeout(timer);
    }, [search, filters.status]);

    useEffect(
        () =>
            router.on('flash', (event) => {
                const data = (event as CustomEvent).detail?.flash
                    ?.invitation as Invitation | undefined;

                if (data) {
                    setInvitation(data);
                }
            }),
        [],
    );

    const invite = (person: Person) =>
        router.post(people.invite.url(person.id), {}, { preserveScroll: true });

    const copy = async (url: string) => {
        try {
            await navigator.clipboard.writeText(url);
            toast.success(
                'Link copied. Send it to them on WhatsApp or by text.',
            );
        } catch {
            toast.error('Copy failed. Select the link and copy it.');
        }
    };

    return (
        <>
            <Head title="People" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="relative w-full max-w-xs">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search name or role"
                            aria-label="Search people"
                            className="pl-9"
                        />
                    </div>
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={filters.status}
                        onValueChange={(value) =>
                            value &&
                            router.get(
                                people.index.url(),
                                {
                                    search: search || undefined,
                                    status:
                                        value === 'archived'
                                            ? 'archived'
                                            : undefined,
                                },
                                {
                                    preserveState: true,
                                    only: ['people', 'filters'],
                                },
                            )
                        }
                        aria-label="Show"
                    >
                        <ToggleGroupItem value="active">Team</ToggleGroupItem>
                        <ToggleGroupItem value="archived">
                            Archived
                        </ToggleGroupItem>
                    </ToggleGroup>
                    <p
                        className="text-sm text-muted-foreground tabular-nums"
                        aria-live="polite"
                    >
                        {plural(page.total, 'person', 'people')}
                    </p>
                    <Button
                        className="ml-auto"
                        onClick={() => setEditing('new')}
                    >
                        <Plus /> Add team member
                    </Button>
                </div>

                {page.data.length === 0 ? (
                    <div className="rounded-xl border bg-card p-8 text-center">
                        <p className="font-medium">
                            {filters.search
                                ? `No one matches "${filters.search}".`
                                : filters.status === 'archived'
                                  ? 'No one is archived.'
                                  : 'No team members yet.'}
                        </p>
                        {!filters.search && filters.status === 'active' && (
                            <p className="mt-1 text-sm text-muted-foreground">
                                Add your first team member to start building
                                rosters.
                            </p>
                        )}
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <table className="w-full text-sm">
                            <thead className="border-b text-left text-muted-foreground">
                                <tr>
                                    <th
                                        scope="col"
                                        className="px-4 py-2.5 font-medium"
                                    >
                                        Name
                                    </th>
                                    <th
                                        scope="col"
                                        className="hidden px-4 py-2.5 font-medium md:table-cell"
                                    >
                                        Works at
                                    </th>
                                    <th
                                        scope="col"
                                        className="hidden px-4 py-2.5 font-medium sm:table-cell"
                                    >
                                        Max hours
                                    </th>
                                    <th
                                        scope="col"
                                        className="hidden px-4 py-2.5 font-medium lg:table-cell"
                                    >
                                        Rate
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-2.5 font-medium"
                                    >
                                        Login
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {page.data.map((person) => (
                                    <tr
                                        key={person.id}
                                        className="border-b last:border-b-0 hover:bg-secondary/60"
                                    >
                                        <td className="px-4 py-2.5">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setEditing(person)
                                                }
                                                className="flex items-center gap-3 text-left"
                                            >
                                                <span
                                                    aria-hidden
                                                    className="flex size-9 shrink-0 items-center justify-center rounded-full border-2 bg-secondary text-xs font-semibold"
                                                    style={{
                                                        borderColor:
                                                            person.colour,
                                                    }}
                                                >
                                                    {person.name
                                                        .split(/\s+/)
                                                        .slice(0, 2)
                                                        .map((p) => p[0])
                                                        .join('')
                                                        .toUpperCase()}
                                                </span>
                                                <span>
                                                    <b className="block font-medium hover:underline">
                                                        {person.name}
                                                    </b>
                                                    <small className="block text-xs text-muted-foreground">
                                                        {person.position} ·{' '}
                                                        {person.employmentLabel}
                                                    </small>
                                                </span>
                                            </button>
                                        </td>
                                        <td className="hidden px-4 py-2.5 md:table-cell">
                                            {person.branches.join(', ')}
                                        </td>
                                        <td className="hidden px-4 py-2.5 tabular-nums sm:table-cell">
                                            {person.maxHours !== null ? (
                                                `${person.maxHours}h`
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    No limit
                                                </span>
                                            )}
                                        </td>
                                        <td className="hidden px-4 py-2.5 tabular-nums lg:table-cell">
                                            {person.hourlyRate !== null
                                                ? new Intl.NumberFormat(
                                                      'en-AU',
                                                      {
                                                          style: 'currency',
                                                          currency,
                                                      },
                                                  ).format(person.hourlyRate)
                                                : '—'}
                                        </td>
                                        <td className="px-4 py-2.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant={
                                                        person.account ===
                                                        'active'
                                                            ? 'default'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {
                                                        ACCOUNT_LABELS[
                                                            person.account
                                                        ]
                                                    }
                                                </Badge>
                                                {person.account !== 'active' &&
                                                    !person.archived && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                invite(person)
                                                            }
                                                        >
                                                            <Link2 />{' '}
                                                            {person.account ===
                                                            'invited'
                                                                ? 'New link'
                                                                : 'Invite'}
                                                        </Button>
                                                    )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {page.lastPage > 1 && (
                    <nav
                        className="flex items-center justify-between text-sm"
                        aria-label="Pages"
                    >
                        <span className="text-muted-foreground">
                            Page {page.currentPage} of {page.lastPage}
                        </span>
                        <div className="flex gap-2">
                            {page.previous && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={page.previous}
                                        preserveScroll
                                        only={['people']}
                                    >
                                        Previous
                                    </Link>
                                </Button>
                            )}
                            {page.next && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={page.next}
                                        preserveScroll
                                        only={['people']}
                                    >
                                        Next
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </nav>
                )}
            </div>

            <PersonDialog
                person={editing}
                branches={branches}
                employmentTypes={employmentTypes}
                currency={currency}
                onClose={() => setEditing(null)}
            />

            <Dialog
                open={invitation !== null}
                onOpenChange={(open) => !open && setInvitation(null)}
            >
                <DialogContent className="sm:max-w-lg">
                    {invitation && (
                        <>
                            <DialogHeader>
                                <DialogTitle>
                                    Invite link for {invitation.employee}
                                </DialogTitle>
                                <DialogDescription>
                                    Send this link to them. It works once, for{' '}
                                    {invitation.days} days, and lets them set a
                                    password to see their shifts and request
                                    leave. It is shown only now.
                                </DialogDescription>
                            </DialogHeader>
                            <Input
                                readOnly
                                value={invitation.url}
                                onFocus={(e) => e.target.select()}
                                aria-label="Invite link"
                            />
                            <DialogFooter>
                                <Button onClick={() => copy(invitation.url)}>
                                    <Copy /> Copy link
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

PeopleIndex.layout = {
    breadcrumbs: [{ title: 'People', href: people.index() }],
};
