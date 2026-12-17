import { Form } from '@inertiajs/react';
import { useState } from 'react';
import OwnershipTransferController from '@/actions/App/Http/Controllers/Team/OwnershipTransferController';
import WorkspaceController from '@/actions/App/Http/Controllers/Team/WorkspaceController';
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

export type DangerZoneProps = {
    name: string;
    candidates: { id: number; name: string; email: string; role: string }[];
};

/**
 * Billing owner only: hand the workspace to another owner / admin, or delete
 * it with everything in it.
 */
export function DangerZone({ danger }: { danger: DangerZoneProps }) {
    const [typed, setTyped] = useState('');

    return (
        <section
            id="danger-zone"
            className="space-y-6 rounded-lg border border-red-200 p-4 dark:border-red-900"
            data-testid="danger-zone"
        >
            <Heading
                variant="small"
                title="Danger zone"
                description="You are this workspace's billing owner."
            />

            <div className="space-y-3">
                <h3 className="text-sm font-medium">Transfer ownership</h3>
                <p className="text-sm text-muted-foreground">
                    Make another owner or admin the billing owner. Your saved
                    cards are removed from this workspace's billing; they add
                    their own before the next renewal. You stay an owner.
                </p>
                {danger.candidates.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Invite someone as owner or admin first.
                    </p>
                ) : (
                    <Form
                        {...OwnershipTransferController.store.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess={['password']}
                        className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-1">
                                    <Label htmlFor="transfer-user">
                                        New billing owner
                                    </Label>
                                    <select
                                        id="transfer-user"
                                        name="user_id"
                                        data-testid="transfer-user"
                                        className="h-9 rounded-md border bg-background px-3 text-sm"
                                    >
                                        {danger.candidates.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name} ({c.role})
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.user_id} />
                                </div>
                                <div className="grid gap-1">
                                    <Label htmlFor="transfer-password">
                                        Your password
                                    </Label>
                                    <PasswordInput
                                        id="transfer-password"
                                        name="password"
                                        autoComplete="current-password"
                                    />
                                    <InputError message={errors.password} />
                                </div>
                                <Button
                                    variant="outline"
                                    disabled={processing}
                                    data-testid="transfer-submit"
                                >
                                    Transfer
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </div>

            <div className="space-y-3">
                <h3 className="text-sm font-medium">Delete workspace</h3>
                <p className="text-sm text-muted-foreground">
                    Cancels the subscription and deletes its channels (with
                    their access tokens), posts, media files, reports, analytics
                    and AI data right away. This cannot be undone.
                </p>
                <Dialog>
                    <DialogTrigger asChild>
                        <Button
                            variant="destructive"
                            data-testid="delete-workspace-button"
                        >
                            Delete workspace
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>Delete {danger.name}?</DialogTitle>
                        <DialogDescription>
                            Everything in this workspace is deleted for every
                            member. Type the workspace name and your password to
                            confirm.
                        </DialogDescription>
                        <Form
                            {...WorkspaceController.destroy.form()}
                            className="space-y-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1">
                                        <Label htmlFor="delete-workspace-name">
                                            Type <strong>{danger.name}</strong>
                                        </Label>
                                        <Input
                                            id="delete-workspace-name"
                                            name="name"
                                            autoComplete="off"
                                            value={typed}
                                            onChange={(e) =>
                                                setTyped(e.target.value)
                                            }
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="delete-workspace-password">
                                            Your password
                                        </Label>
                                        <PasswordInput
                                            id="delete-workspace-password"
                                            name="password"
                                            autoComplete="current-password"
                                        />
                                        <InputError message={errors.password} />
                                    </div>
                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button variant="secondary">
                                                Cancel
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            variant="destructive"
                                            disabled={
                                                processing ||
                                                typed !== danger.name
                                            }
                                            data-testid="delete-workspace-confirm"
                                        >
                                            Delete workspace
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </section>
    );
}
