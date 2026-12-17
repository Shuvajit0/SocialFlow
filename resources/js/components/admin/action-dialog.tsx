import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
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

type FormDefinition = {
    action: string;
    method: 'get' | 'post' | 'put' | 'patch' | 'delete';
};

/**
 * Every super-admin action goes through this dialog: a required reason
 * (stored in the audit log) plus any extra fields the action needs.
 */
export function ActionDialog({
    form,
    trigger,
    title,
    description,
    submitLabel,
    destructive = false,
    children,
    testId,
    triggerVariant,
    triggerSize = 'sm',
    disabled = false,
}: {
    form: FormDefinition;
    trigger: string;
    title: string;
    description?: string;
    submitLabel?: string;
    destructive?: boolean;
    children?: (errors: Record<string, string>) => ReactNode;
    testId?: string;
    triggerVariant?: 'default' | 'outline' | 'destructive' | 'secondary';
    triggerSize?: 'sm' | 'default';
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const id = `reason-${testId ?? trigger.replace(/\W+/g, '-').toLowerCase()}`;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant={
                        triggerVariant ??
                        (destructive ? 'destructive' : 'outline')
                    }
                    size={triggerSize}
                    data-testid={testId}
                    disabled={disabled}
                >
                    {trigger}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                {description && (
                    <DialogDescription>{description}</DialogDescription>
                )}
                <Form
                    {...form}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    resetOnSuccess
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {children?.(errors)}
                            <div className="grid gap-2">
                                <label
                                    htmlFor={id}
                                    className="text-sm font-medium"
                                >
                                    Reason (saved in the audit log)
                                </label>
                                <textarea
                                    id={id}
                                    name="reason"
                                    rows={3}
                                    required
                                    minLength={5}
                                    maxLength={1000}
                                    data-testid="admin-reason"
                                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                                />
                                <InputError message={errors.reason} />
                                {Object.entries(errors)
                                    .filter(
                                        ([key]) =>
                                            ![
                                                'reason',
                                                'plan',
                                                'ends_at',
                                                'days',
                                                'credits',
                                            ].includes(key),
                                    )
                                    .map(([key, message]) => (
                                        <InputError
                                            key={key}
                                            message={message}
                                        />
                                    ))}
                            </div>
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary" type="button">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    variant={
                                        destructive ? 'destructive' : 'default'
                                    }
                                    disabled={processing}
                                    data-testid="admin-confirm"
                                >
                                    {submitLabel ?? trigger}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
