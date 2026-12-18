import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Film, ImageIcon, Trash2, Upload } from 'lucide-react';
import { useRef } from 'react';
import MediaController from '@/actions/App/Http/Controllers/MediaController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/i18n';
import { index } from '@/routes/media';

type MediaItem = {
    id: number;
    name: string;
    type: 'image' | 'video';
    mime: string;
    size: number;
    width: number | null;
    height: number | null;
    duration: number | null;
    status: 'pending' | 'processing' | 'ready' | 'skipped' | 'failed';
    error: string | null;
    url: string | null;
    thumb_url: string | null;
    expires_at: string | null;
    created_at: string | null;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
};

const statusLabel: Record<MediaItem['status'], string> = {
    pending: 'Queued',
    processing: 'Processing',
    ready: 'Ready',
    skipped: 'Ready (no preview)',
    failed: 'Failed',
};

function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(0)} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

function expiryLabel(expiresAt: string | null): string {
    if (expiresAt === null) {
        return 'Kept (used by a post)';
    }

    const days = Math.ceil(
        (new Date(expiresAt).getTime() - Date.now()) / 86_400_000,
    );

    if (days <= 0) {
        return 'Deleting soon';
    }

    return `Deleted in ${days} day${days === 1 ? '' : 's'} if unused`;
}

export default function MediaLibrary({
    media,
    canManage,
    accept,
    status,
}: {
    media: Paginated<MediaItem>;
    canManage: boolean;
    accept: string;
    status?: string;
}) {
    const { t } = useTranslation();
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ file: File | null }>({ file: null });
    const { errors } = usePage().props as { errors: Record<string, string> };

    const upload = (file: File) => {
        form.transform(() => ({ file }));
        form.post(MediaController.store.url(), {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                form.reset();

                if (input.current) {
                    input.current.value = '';
                }
            },
        });
    };

    const remove = (item: MediaItem) => {
        if (!window.confirm(`Delete ${item.name}?`)) {
            return;
        }

        router.delete(MediaController.destroy.url(item.id), {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Media" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Media library"
                        description="Images and videos for your posts. Unused files are deleted automatically after your plan's retention period."
                    />

                    {canManage && (
                        <div className="flex flex-col items-end gap-1">
                            <input
                                ref={input}
                                type="file"
                                accept={accept}
                                className="hidden"
                                data-testid="media-file-input"
                                onChange={(e) => {
                                    const file = e.target.files?.[0];

                                    if (file) {
                                        upload(file);
                                    }
                                }}
                            />
                            <Button
                                onClick={() => input.current?.click()}
                                disabled={form.processing}
                            >
                                <Upload />
                                {form.processing
                                    ? `Uploading${form.progress?.percentage ? ` ${form.progress.percentage}%` : '…'}`
                                    : 'Upload'}
                            </Button>
                            <InputError message={form.errors.file} />
                        </div>
                    )}
                </div>

                {status && (
                    <p className="text-sm font-medium text-green-600">
                        {status}
                    </p>
                )}
                <InputError message={errors.media} />

                {media.data.length === 0 ? (
                    <EmptyState
                        icon={ImageIcon}
                        testId="media-empty"
                        title={t('Your media library is empty')}
                        description={t(
                            'Upload images and videos once and attach them to any post. Files not used in a post are cleaned up after your plan’s retention period.',
                        )}
                        action={
                            canManage
                                ? {
                                      label: t('Upload an image or video'),
                                      onClick: () => input.current?.click(),
                                  }
                                : null
                        }
                    />
                ) : (
                    <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                        {media.data.map((item) => (
                            <li
                                key={item.id}
                                className="group flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70"
                            >
                                <div className="relative flex aspect-square items-center justify-center bg-muted">
                                    {item.thumb_url ? (
                                        <img
                                            src={item.thumb_url}
                                            alt={item.name}
                                            className="size-full object-cover"
                                            loading="lazy"
                                        />
                                    ) : item.type === 'video' ? (
                                        <Film className="size-10 text-muted-foreground" />
                                    ) : (
                                        <ImageIcon className="size-10 text-muted-foreground" />
                                    )}
                                    {item.type === 'video' &&
                                        item.thumb_url && (
                                            <Film className="absolute bottom-2 left-2 size-5 text-white drop-shadow" />
                                        )}
                                    {canManage && (
                                        <Button
                                            size="icon"
                                            variant="destructive"
                                            className="absolute top-2 right-2 size-8 opacity-0 transition group-hover:opacity-100 focus-visible:opacity-100"
                                            onClick={() => remove(item)}
                                            aria-label={`Delete ${item.name}`}
                                        >
                                            <Trash2 />
                                        </Button>
                                    )}
                                </div>
                                <div className="flex flex-1 flex-col gap-1 p-3">
                                    <p
                                        className="truncate text-sm font-medium"
                                        title={item.name}
                                    >
                                        {item.name}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {formatSize(item.size)}
                                        {item.width && item.height
                                            ? ` · ${item.width}×${item.height}`
                                            : ''}
                                        {item.duration
                                            ? ` · ${item.duration.toFixed(1)}s`
                                            : ''}
                                    </p>
                                    <div className="mt-auto flex flex-wrap items-center gap-1 pt-1">
                                        <Badge
                                            variant={
                                                item.status === 'failed'
                                                    ? 'destructive'
                                                    : 'secondary'
                                            }
                                            title={item.error ?? undefined}
                                        >
                                            {statusLabel[item.status]}
                                        </Badge>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {expiryLabel(item.expires_at)}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {media.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <Button
                            variant="outline"
                            disabled={!media.prev_page_url}
                            onClick={() =>
                                media.prev_page_url &&
                                router.visit(media.prev_page_url)
                            }
                        >
                            Previous
                        </Button>
                        <span className="text-muted-foreground">
                            Page {media.current_page} of {media.last_page}
                        </span>
                        <Button
                            variant="outline"
                            disabled={!media.next_page_url}
                            onClick={() =>
                                media.next_page_url &&
                                router.visit(media.next_page_url)
                            }
                        >
                            Next
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

MediaLibrary.layout = {
    breadcrumbs: [
        {
            title: 'Media',
            href: index(),
        },
    ],
};
