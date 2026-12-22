import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { accept } from '@/routes/invitations';
import { login } from '@/routes';

type Props = {
    invitation: {
        token: string;
        name: string;
        email: string | null;
        company: string;
    } | null;
};

/** Opened from an invite link: set an email and password to get into the employee app. */
export default function AcceptInvitation({ invitation }: Props) {
    if (invitation === null) {
        return (
            <>
                <Head title="Invite link expired" />
                <div className="grid gap-4 text-center">
                    <p className="text-muted-foreground">
                        This invite link has expired or was already used. Ask
                        your manager for a new one.
                    </p>
                    <TextLink href={login()} className="justify-self-center">
                        Log in instead
                    </TextLink>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Set up your login" />
            <p className="-mt-2 mb-6 text-center text-sm text-muted-foreground">
                Hi {invitation.name}. You've been added to the{' '}
                {invitation.company} team.
            </p>
            <Form
                {...accept.form(invitation.token)}
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                defaultValue={invitation.email ?? ''}
                                required
                                autoFocus={!invitation.email}
                            />
                            <InputError message={errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                required
                                autoFocus={!!invitation.email}
                            />
                            <InputError message={errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Confirm password
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                required
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>
                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Set up my login
                        </Button>
                    </div>
                )}
            </Form>
        </>
    );
}

AcceptInvitation.layout = {
    title: 'Welcome to ShiftGrid',
    description: 'Choose a password to see your shifts and request leave.',
};
