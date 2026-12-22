import { Head, router, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import app from '@/routes/app';

type Props = {
    leaveTypes: { id: number; name: string }[];
    tomorrow: string;
    requests: {
        id: number;
        type: string;
        dates: string;
        status: 'pending' | 'approved' | 'declined' | 'cancelled';
        statusLabel: string;
        decisionNote: string | null;
        canCancel: boolean;
    }[];
};

const STATUS_CLASSES: Record<Props['requests'][number]['status'], string> = {
    pending: 'border text-foreground',
    approved: 'bg-primary text-primary-foreground',
    declined: 'bg-destructive/10 text-destructive',
    cancelled: 'text-muted-foreground',
};

/** Employee app: request leave, see and cancel my requests. */
export default function MyRequests({ leaveTypes, tomorrow, requests }: Props) {
    const form = useForm({
        leave_type_id: String(leaveTypes[0]?.id ?? ''),
        starts_on: tomorrow,
        ends_on: tomorrow,
        reason: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(app.leaveRequests.store.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset('reason'),
        });
    };

    return (
        <>
            <Head title="Requests" />
            <h1 className="text-2xl font-semibold">Requests</h1>

            <form
                onSubmit={submit}
                className="mt-4 grid gap-4 rounded-2xl border bg-card p-4"
            >
                <h2 className="font-semibold">Request leave</h2>
                <div className="grid gap-1.5">
                    <Label htmlFor="leave_type_id">Type</Label>
                    {/* Native select: the phone's own picker, and no menu library in the PWA. */}
                    <select
                        id="leave_type_id"
                        value={form.data.leave_type_id}
                        onChange={(e) =>
                            form.setData('leave_type_id', e.target.value)
                        }
                        className="h-11 w-full rounded-md border border-input bg-transparent px-3 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >
                        {leaveTypes.map((type) => (
                            <option key={type.id} value={String(type.id)}>
                                {type.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid grid-cols-2 gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="starts_on">From</Label>
                        <Input
                            id="starts_on"
                            type="date"
                            min={tomorrow}
                            className="min-h-11"
                            value={form.data.starts_on}
                            onChange={(e) => {
                                form.setData((data) => ({
                                    ...data,
                                    starts_on: e.target.value,
                                    ends_on:
                                        data.ends_on < e.target.value
                                            ? e.target.value
                                            : data.ends_on,
                                }));
                            }}
                            required
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="ends_on">To</Label>
                        <Input
                            id="ends_on"
                            type="date"
                            min={form.data.starts_on}
                            className="min-h-11"
                            value={form.data.ends_on}
                            onChange={(e) =>
                                form.setData('ends_on', e.target.value)
                            }
                            required
                        />
                    </div>
                </div>
                <InputError
                    message={form.errors.starts_on ?? form.errors.ends_on}
                />
                <div className="grid gap-1.5">
                    <Label htmlFor="reason">Reason (optional)</Label>
                    <Input
                        id="reason"
                        className="min-h-11"
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                        maxLength={500}
                    />
                </div>
                <Button
                    type="submit"
                    className="min-h-11"
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />}
                    Send leave request
                </Button>
            </form>

            <section className="mt-6" aria-labelledby="my-requests">
                <h2 id="my-requests" className="font-semibold">
                    My requests
                </h2>
                {requests.length === 0 ? (
                    <p className="mt-2 text-sm text-muted-foreground">
                        No requests yet.
                    </p>
                ) : (
                    <ul className="mt-2 divide-y rounded-xl border bg-card">
                        {requests.map((request) => (
                            <li
                                key={request.id}
                                className="flex min-h-14 items-center gap-3 px-4 py-2.5"
                            >
                                <span className="flex-1">
                                    <span className="block text-sm font-medium">
                                        {request.type} leave · {request.dates}
                                    </span>
                                    {request.decisionNote && (
                                        <span className="block text-xs text-muted-foreground">
                                            {request.decisionNote}
                                        </span>
                                    )}
                                </span>
                                <span
                                    className={cn(
                                        'rounded-full px-2 py-0.5 text-xs font-medium',
                                        STATUS_CLASSES[request.status],
                                    )}
                                >
                                    {request.statusLabel}
                                </span>
                                {request.canCancel && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="min-h-11"
                                        onClick={() =>
                                            router.post(
                                                app.leaveRequests.cancel.url(
                                                    request.id,
                                                ),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Cancel
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </>
    );
}
