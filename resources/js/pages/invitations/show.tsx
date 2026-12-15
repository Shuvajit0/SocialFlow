import { Form, Head, Link } from '@inertiajs/react';
import InvitationAcceptController from '@/actions/App/Http/Controllers/Team/InvitationAcceptController';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

type State = 'valid' | 'expired' | 'used' | 'wrong_user';

export default function ShowInvitation({
    invitation,
    token,
    state,
    loggedIn,
    userEmail,
}: {
    invitation: {
        id: number;
        email: string;
        role: string;
        workspace: string;
        inviter: string | null;
    };
    token: string;
    state: State;
    loggedIn: boolean;
    userEmail: string | null;
}) {
    return (
        <>
            <Head title={`Join ${invitation.workspace}`} />
            <div className="flex flex-col gap-6 text-center">
                <p className="text-sm" data-testid="invitation-summary">
                    {invitation.inviter ?? 'Someone'} invited{' '}
                    <strong>{invitation.email}</strong> to join{' '}
                    <strong>{invitation.workspace}</strong> as{' '}
                    <span className="capitalize">{invitation.role}</span>.
                </p>

                {state === 'expired' && (
                    <p className="text-sm text-destructive" role="alert">
                        This invitation has expired. Ask for a new one.
                    </p>
                )}
                {state === 'used' && (
                    <p className="text-sm text-destructive" role="alert">
                        This invitation has already been used.
                    </p>
                )}
                {state === 'wrong_user' && (
                    <p className="text-sm text-destructive" role="alert">
                        This invitation is for {invitation.email}, but you are
                        logged in as {userEmail}. Log in with the invited
                        account to accept it.
                    </p>
                )}

                {state === 'valid' && loggedIn && (
                    <Form
                        {...InvitationAcceptController.accept.form(
                            invitation.id,
                        )}
                        transform={(data) => ({ ...data, token })}
                        disableWhileProcessing
                        className="grid gap-2"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Button type="submit" disabled={processing}>
                                    Accept invitation
                                </Button>
                                <InputError message={errors.invitation} />
                            </>
                        )}
                    </Form>
                )}

                {state === 'valid' && !loggedIn && (
                    <div className="grid gap-3">
                        <Button asChild>
                            <Link
                                href={register({
                                    query: { email: invitation.email },
                                })}
                            >
                                Create an account
                            </Link>
                        </Button>
                        <p className="text-sm text-muted-foreground">
                            Already have an account?{' '}
                            <TextLink href={login()}>Log in</TextLink>
                        </p>
                    </div>
                )}

                {state !== 'valid' && loggedIn && (
                    <TextLink href={dashboard()}>Go to your dashboard</TextLink>
                )}
            </div>
        </>
    );
}

ShowInvitation.layout = {
    title: 'Workspace invitation',
    description: 'Join your team on SocialFlow',
};
