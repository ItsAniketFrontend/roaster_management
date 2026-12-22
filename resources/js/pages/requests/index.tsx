import { Head, Link, router } from '@inertiajs/react';
import { CalendarX2, Check, X } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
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
import { plural } from '@/lib/roster';
import { cn } from '@/lib/utils';
import leaveRequests from '@/routes/leave-requests';
import requestsRoutes from '@/routes/requests';

type LeaveCard = {
    id: number;
    employee: string;
    position: string;
    colour: string;
    type: string;
    dates: string;
    days: number;
    reason: string | null;
    status: 'pending' | 'approved' | 'declined';
    statusLabel: string;
    decisionNote: string | null;
    shifts: { date: string; label: string; branch: string }[];
    othersOnLeave: string[];
};

type Props = {
    show: 'waiting' | 'decided';
    waiting: number;
    requests: LeaveCard[];
};

const failed = {
    onError: (errors: Record<string, string>) =>
        toast.error(Object.values(errors)[0] ?? 'That could not be saved.'),
    onHttpException: () => {
        toast.error('That could not be saved. Reload the page and try again.');

        return false;
    },
};

export default function RequestsIndex({ show, waiting, requests }: Props) {
    const [declining, setDeclining] = useState<LeaveCard | null>(null);
    const [note, setNote] = useState('');

    // Optimistic: the card leaves the list at once and comes back if the server refuses.
    const decide = (
        card: LeaveCard,
        action: 'approve' | 'decline',
        data: Record<string, string> = {},
    ) => {
        const url =
            action === 'approve'
                ? leaveRequests.approve.url(card.id)
                : leaveRequests.decline.url(card.id);

        router.post(url, data, {
            ...failed,
            preserveScroll: true,
            optimistic: (props) => ({
                requests: (props.requests as LeaveCard[]).filter(
                    (r) => r.id !== card.id,
                ),
                waiting: Math.max(0, (props.waiting as number) - 1),
            }),
        });
    };

    return (
        <>
            <Head title="Requests" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <nav className="flex gap-2" aria-label="Requests">
                    <Button
                        variant={show === 'waiting' ? 'default' : 'outline'}
                        size="sm"
                        asChild
                    >
                        <Link href={requestsRoutes.index()} preserveScroll>
                            Waiting ({waiting})
                        </Link>
                    </Button>
                    <Button
                        variant={show === 'decided' ? 'default' : 'outline'}
                        size="sm"
                        asChild
                    >
                        <Link
                            href={requestsRoutes.index({
                                query: { show: 'decided' },
                            })}
                            preserveScroll
                        >
                            Decided
                        </Link>
                    </Button>
                </nav>

                {requests.length === 0 ? (
                    <div className="rounded-xl border bg-card p-8 text-center">
                        <CalendarX2 className="mx-auto mb-2 size-6 text-muted-foreground" />
                        <p className="font-medium">
                            {show === 'waiting'
                                ? 'No requests waiting.'
                                : 'Nothing decided yet.'}
                        </p>
                        {show === 'waiting' && (
                            <p className="mt-1 text-sm text-muted-foreground">
                                Leave requests from the employee app land here.
                            </p>
                        )}
                    </div>
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {requests.map((card) => (
                            <li
                                key={card.id}
                                className="flex flex-col gap-3 rounded-xl border bg-card p-4"
                            >
                                <div className="flex items-start gap-3">
                                    <span
                                        aria-hidden
                                        className="flex size-9 shrink-0 items-center justify-center rounded-full border-2 bg-secondary text-xs font-semibold"
                                        style={{ borderColor: card.colour }}
                                    >
                                        {card.employee
                                            .split(/\s+/)
                                            .slice(0, 2)
                                            .map((p) => p[0])
                                            .join('')
                                            .toUpperCase()}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium">
                                            {card.employee}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {card.type} leave · {card.dates} ·{' '}
                                            {plural(card.days, 'day')}
                                        </p>
                                    </div>
                                    {card.status !== 'pending' && (
                                        <span
                                            className={cn(
                                                'rounded-full px-2 py-0.5 text-xs font-medium',
                                                card.status === 'approved'
                                                    ? 'bg-primary text-primary-foreground'
                                                    : 'border text-muted-foreground',
                                            )}
                                        >
                                            {card.statusLabel}
                                        </span>
                                    )}
                                </div>

                                {card.reason && (
                                    <p className="text-sm">“{card.reason}”</p>
                                )}
                                {card.decisionNote && (
                                    <p className="text-sm text-muted-foreground">
                                        Note: {card.decisionNote}
                                    </p>
                                )}

                                {card.status === 'pending' && (
                                    <div className="rounded-lg bg-secondary p-3 text-sm">
                                        {card.shifts.length === 0 ? (
                                            <p className="text-muted-foreground">
                                                No shifts in this period.
                                            </p>
                                        ) : (
                                            <>
                                                <p className="font-medium">
                                                    Approving removes{' '}
                                                    {plural(
                                                        card.shifts.length,
                                                        'shift',
                                                    )}
                                                    :
                                                </p>
                                                <ul className="mt-1 text-muted-foreground">
                                                    {card.shifts.map(
                                                        (shift, i) => (
                                                            <li key={i}>
                                                                {shift.date} ·{' '}
                                                                {shift.label} ·{' '}
                                                                {shift.branch}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            </>
                                        )}
                                        {card.othersOnLeave.length > 0 && (
                                            <p className="mt-2 text-muted-foreground">
                                                Also on leave then:{' '}
                                                {card.othersOnLeave.join(', ')}
                                            </p>
                                        )}
                                    </div>
                                )}

                                {card.status === 'pending' && (
                                    <div className="mt-auto flex justify-end gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                setNote('');
                                                setDeclining(card);
                                            }}
                                        >
                                            <X /> Decline
                                        </Button>
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                decide(card, 'approve')
                                            }
                                        >
                                            <Check /> Approve
                                        </Button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <Dialog
                open={declining !== null}
                onOpenChange={(open) => !open && setDeclining(null)}
            >
                <DialogContent className="sm:max-w-md">
                    {declining && (
                        <form
                            className="grid gap-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                decide(
                                    declining,
                                    'decline',
                                    note.trim() ? { note: note.trim() } : {},
                                );
                                setDeclining(null);
                            }}
                        >
                            <DialogHeader>
                                <DialogTitle>
                                    Decline {declining.employee}'s leave?
                                </DialogTitle>
                                <DialogDescription>
                                    {declining.type} leave · {declining.dates}.
                                    They will see your note in the app.
                                </DialogDescription>
                            </DialogHeader>
                            <div className="grid gap-1.5">
                                <Label htmlFor="decline-note">
                                    Note (optional)
                                </Label>
                                <Input
                                    id="decline-note"
                                    value={note}
                                    onChange={(e) => setNote(e.target.value)}
                                    maxLength={200}
                                    placeholder="For example: we're short that weekend"
                                />
                            </div>
                            <DialogFooter className="gap-2">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => setDeclining(null)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" variant="destructive">
                                    Decline
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

RequestsIndex.layout = {
    breadcrumbs: [{ title: 'Requests', href: requestsRoutes.index() }],
};
