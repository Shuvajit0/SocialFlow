import { Form, Link } from '@inertiajs/react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type OwnedWorkspace = { id: number; name: string };

/**
 * Account deletion (AccountEraser): password + typed DELETE. While the user is
 * the billing owner of a workspace, they must transfer or delete it first.
 */
export default function DeleteUser({
    ownedWorkspaces = [],
}: {
    ownedWorkspaces?: OwnedWorkspace[];
}) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const blocked = ownedWorkspaces.length > 0;

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Delete account"
                description="Delete your account and your personal data, right away"
            />
            <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                <div className="relative space-y-0.5 text-red-600 dark:text-red-100">
                    <p className="font-medium">Warning</p>
                    <p className="text-sm">
                        Please proceed with caution, this cannot be undone.
                    </p>
                </div>

                {blocked && (
                    <div
                        className="space-y-1 text-sm text-red-700 dark:text-red-100"
                        data-testid="delete-user-blocked"
                    >
                        <p>
                            You are the billing owner of{' '}
                            {ownedWorkspaces.map((w) => w.name).join(', ')}.
                            Transfer each workspace to another owner or admin,
                            or delete it, in its workspace settings first.
                        </p>
                        <Link
                            href="/workspace/settings#danger-zone"
                            className="font-medium underline"
                        >
                            Open workspace settings
                        </Link>
                    </div>
                )}

                <Dialog>
                    <DialogTrigger asChild>
                        <Button
                            variant="destructive"
                            data-test="delete-user-button"
                            disabled={blocked}
                        >
                            Delete account
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>
                            Are you sure you want to delete your account?
                        </DialogTitle>
                        <DialogDescription>
                            Your profile, memberships, notifications, passkeys
                            and data exports are deleted right away and cannot
                            be restored. Posts you wrote in other people’s
                            workspaces stay there without your name. Enter your
                            password and type DELETE to confirm.
                        </DialogDescription>

                        <Form
                            {...ProfileController.destroy.form()}
                            options={{
                                preserveScroll: true,
                            }}
                            onError={() => passwordInput.current?.focus()}
                            resetOnSuccess
                            className="space-y-6"
                        >
                            {({ resetAndClearErrors, processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="password"
                                            className="sr-only"
                                        >
                                            Password
                                        </Label>

                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            ref={passwordInput}
                                            placeholder="Password"
                                            autoComplete="current-password"
                                        />

                                        <InputError message={errors.password} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="confirmation">
                                            Type DELETE to confirm
                                        </Label>
                                        <Input
                                            id="confirmation"
                                            name="confirmation"
                                            autoComplete="off"
                                            data-test="delete-user-confirmation"
                                        />
                                        <InputError
                                            message={
                                                errors.confirmation ??
                                                errors.account
                                            }
                                        />
                                    </div>

                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                variant="secondary"
                                                onClick={() =>
                                                    resetAndClearErrors()
                                                }
                                            >
                                                Cancel
                                            </Button>
                                        </DialogClose>

                                        <Button
                                            variant="destructive"
                                            disabled={processing}
                                            asChild
                                        >
                                            <button
                                                type="submit"
                                                data-test="confirm-delete-user-button"
                                            >
                                                Delete account
                                            </button>
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    );
}
