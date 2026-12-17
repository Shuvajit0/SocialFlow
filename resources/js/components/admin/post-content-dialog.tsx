import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { postJson } from '@/lib/json-request';
import { content as contentRoute } from '@/routes/admin/posts';

type Content = {
    content: string;
    overrides: { channel: string | null; content: string }[];
};

/**
 * Post text is never on the admin pages; reading it needs a reason and is
 * recorded in the audit log.
 */
export function PostContentDialog({ postId }: { postId: number }) {
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [result, setResult] = useState<Content | null>(null);

    const submit = async () => {
        setBusy(true);
        setError(null);
        const response = await postJson(contentRoute.url(postId), { reason });
        setBusy(false);

        if (response.status === 200) {
            setResult(response.body as Content);
        } else {
            setError(
                response.errors.reason ??
                    response.message ??
                    'Could not load the post.',
            );
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    setResult(null);
                    setReason('');
                    setError(null);
                }
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    Show content
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Post #{postId}</DialogTitle>
                {result === null ? (
                    <>
                        <DialogDescription>
                            Customer content is private. Viewing it is recorded
                            in the audit log with your reason.
                        </DialogDescription>
                        <label
                            htmlFor={`content-reason-${postId}`}
                            className="text-sm font-medium"
                        >
                            Reason
                        </label>
                        <textarea
                            id={`content-reason-${postId}`}
                            rows={3}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                        />
                        <InputError message={error ?? undefined} />
                        <Button onClick={submit} disabled={busy}>
                            Show content
                        </Button>
                    </>
                ) : (
                    <div className="space-y-3 text-sm">
                        <p className="whitespace-pre-wrap">{result.content}</p>
                        {result.overrides.map((o, i) => (
                            <div key={i} className="rounded border p-2">
                                <div className="text-xs text-muted-foreground">
                                    {o.channel ?? 'Channel'} override
                                </div>
                                <p className="whitespace-pre-wrap">
                                    {o.content}
                                </p>
                            </div>
                        ))}
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
