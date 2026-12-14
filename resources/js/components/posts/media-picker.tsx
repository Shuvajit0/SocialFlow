import {
    Clock,
    Film,
    GripVertical,
    ImageIcon,
    ImageOff,
    Plus,
    Upload,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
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
import { cn } from '@/lib/utils';
import type { ComposerMedia } from '@/types/posts';

export function daysUntil(iso: string): number {
    return Math.max(
        0,
        Math.ceil((new Date(iso).getTime() - Date.now()) / 86_400_000),
    );
}

function Thumb({ media }: { media: ComposerMedia }) {
    if (media.thumb_url) {
        return (
            <img
                src={media.thumb_url}
                alt={media.name}
                className="size-full object-cover"
                draggable={false}
            />
        );
    }

    return media.type === 'video' ? (
        <Film className="size-8 text-muted-foreground" />
    ) : (
        <ImageIcon className="size-8 text-muted-foreground" />
    );
}

/**
 * Attached media (drag to reorder), a picker for the media library and an
 * upload button. `showExpiry`: the post is (or will be) a draft, so media
 * with an expiry will be deleted if the post is never scheduled.
 */
export function MediaPicker({
    attached,
    removed,
    library,
    onChange,
    onUpload,
    uploading,
    accept,
    showExpiry,
    disabled,
}: {
    attached: ComposerMedia[];
    removed: ComposerMedia[];
    library: ComposerMedia[];
    onChange: (ids: number[]) => void;
    onUpload: (file: File) => void;
    uploading: boolean;
    accept: string;
    showExpiry: boolean;
    disabled: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [picked, setPicked] = useState<number[]>([]);
    const [dragIndex, setDragIndex] = useState<number | null>(null);
    const [overIndex, setOverIndex] = useState<number | null>(null);
    const input = useRef<HTMLInputElement>(null);

    const ids = attached.map((m) => m.id);

    const move = (from: number, to: number) => {
        if (from === to) {
            return;
        }

        const next = [...ids];
        const [item] = next.splice(from, 1);
        next.splice(to, 0, item);
        onChange(next);
    };

    const available = library.filter(
        (m) => !ids.includes(m.id) && m.status !== 'failed',
    );

    return (
        <div className="space-y-3">
            {attached.length > 0 && (
                <ol
                    className="flex flex-wrap gap-3"
                    data-testid="attached-media"
                >
                    {attached.map((m, index) => (
                        <li
                            key={m.id}
                            draggable={!disabled}
                            onDragStart={(e) => {
                                setDragIndex(index);
                                e.dataTransfer.effectAllowed = 'move';
                            }}
                            onDragOver={(e) => {
                                e.preventDefault();
                                setOverIndex(index);
                            }}
                            onDragLeave={() => setOverIndex(null)}
                            onDrop={(e) => {
                                e.preventDefault();

                                if (dragIndex !== null) {
                                    move(dragIndex, index);
                                }

                                setDragIndex(null);
                                setOverIndex(null);
                            }}
                            onDragEnd={() => {
                                setDragIndex(null);
                                setOverIndex(null);
                            }}
                            className={cn(
                                'group relative w-28 overflow-hidden rounded-lg border bg-card',
                                !disabled && 'cursor-grab',
                                dragIndex === index && 'opacity-40',
                                overIndex === index &&
                                    dragIndex !== index &&
                                    'ring-2 ring-primary',
                            )}
                        >
                            <div className="relative flex aspect-square items-center justify-center bg-muted">
                                <Thumb media={m} />
                                <span className="absolute top-1 left-1 rounded bg-black/60 px-1.5 text-[10px] font-medium text-white">
                                    {index + 1}
                                </span>
                                {!disabled && (
                                    <GripVertical className="absolute bottom-1 left-1 size-4 text-white drop-shadow" />
                                )}
                                {!disabled && (
                                    <button
                                        type="button"
                                        className="absolute top-1 right-1 rounded-full bg-black/60 p-0.5 text-white opacity-0 transition group-hover:opacity-100 focus-visible:opacity-100"
                                        onClick={() =>
                                            onChange(
                                                ids.filter((id) => id !== m.id),
                                            )
                                        }
                                        aria-label={`Remove ${m.name}`}
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                )}
                            </div>
                            <div className="space-y-1 p-1.5">
                                <p
                                    className="truncate text-[11px]"
                                    title={m.name}
                                >
                                    {m.name}
                                </p>
                                {(m.status === 'pending' ||
                                    m.status === 'processing') && (
                                    <Badge variant="secondary">
                                        Processing
                                    </Badge>
                                )}
                                {m.status === 'failed' && (
                                    <Badge variant="destructive">Failed</Badge>
                                )}
                                {showExpiry && m.expires_at && (
                                    <Badge
                                        variant="outline"
                                        className="border-amber-300 text-amber-700 dark:text-amber-400"
                                        title="Media only used by drafts is deleted after your plan's retention period. Scheduling the post keeps it."
                                    >
                                        <Clock />
                                        {daysUntil(m.expires_at) === 0
                                            ? 'Deleted soon'
                                            : `Deleted in ${daysUntil(m.expires_at)}d`}
                                    </Badge>
                                )}
                            </div>
                        </li>
                    ))}
                </ol>
            )}

            {removed.length > 0 && (
                <div className="flex items-start gap-2 rounded-lg border border-dashed border-destructive/50 bg-destructive/5 p-3 text-sm">
                    <ImageOff className="mt-0.5 size-4 shrink-0 text-destructive" />
                    <div>
                        <p className="font-medium">
                            Media removed:{' '}
                            {removed.map((m) => m.name).join(', ')}
                        </p>
                        <p className="text-muted-foreground">
                            {removed.length === 1 ? 'It was' : 'They were'}{' '}
                            deleted after the retention period while this post
                            was a draft. Saving drops{' '}
                            {removed.length === 1 ? 'it' : 'them'} from the
                            post; upload again if you still need{' '}
                            {removed.length === 1 ? 'it' : 'them'}.
                        </p>
                    </div>
                </div>
            )}

            {!disabled && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            setPicked([]);
                            setOpen(true);
                        }}
                    >
                        <Plus /> From library
                    </Button>
                    <input
                        ref={input}
                        type="file"
                        accept={accept}
                        className="hidden"
                        data-testid="composer-file-input"
                        onChange={(e) => {
                            const file = e.target.files?.[0];

                            if (file) {
                                onUpload(file);
                            }

                            e.target.value = '';
                        }}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={uploading}
                        onClick={() => input.current?.click()}
                    >
                        <Upload /> {uploading ? 'Uploading…' : 'Upload new'}
                    </Button>
                    {attached.length > 1 && (
                        <span className="self-center text-xs text-muted-foreground">
                            Drag to reorder
                        </span>
                    )}
                </div>
            )}

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Media library</DialogTitle>
                        <DialogDescription>
                            Pick images or videos to attach, in the order you
                            click them.
                        </DialogDescription>
                    </DialogHeader>
                    {available.length === 0 ? (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            Nothing else in the library. Upload a file instead.
                        </p>
                    ) : (
                        <ul className="grid max-h-[60vh] grid-cols-3 gap-2 overflow-y-auto sm:grid-cols-4">
                            {available.map((m) => {
                                const position = picked.indexOf(m.id);

                                return (
                                    <li key={m.id}>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setPicked((p) =>
                                                    position === -1
                                                        ? [...p, m.id]
                                                        : p.filter(
                                                              (id) =>
                                                                  id !== m.id,
                                                          ),
                                                )
                                            }
                                            className={cn(
                                                'relative flex aspect-square w-full items-center justify-center overflow-hidden rounded-md border bg-muted',
                                                position !== -1 &&
                                                    'ring-2 ring-primary',
                                            )}
                                            aria-pressed={position !== -1}
                                            aria-label={m.name}
                                        >
                                            <Thumb media={m} />
                                            {position !== -1 && (
                                                <span className="absolute top-1 right-1 flex size-5 items-center justify-center rounded-full bg-primary text-[11px] text-primary-foreground">
                                                    {position + 1}
                                                </span>
                                            )}
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            disabled={picked.length === 0}
                            onClick={() => {
                                onChange([...ids, ...picked]);
                                setOpen(false);
                            }}
                        >
                            Attach {picked.length > 0 ? picked.length : ''}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
