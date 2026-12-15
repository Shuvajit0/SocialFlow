import { Form, Head, Link } from '@inertiajs/react';
import { Settings } from 'lucide-react';
import ChannelController from '@/actions/App/Http/Controllers/ChannelController';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index, settings } from '@/routes/channels';

type Channel = {
    id: number;
    provider: string;
    name: string;
    avatar: string | null;
    status: 'active' | 'needs_reconnect' | 'disconnected';
    token_expires_at: string | null;
};

type Provider = { value: string; label: string };

const statusLabel: Record<Channel['status'], string> = {
    active: 'Active',
    needs_reconnect: 'Needs reconnect',
    disconnected: 'Disconnected',
};

export default function Channels({
    channels,
    providers,
    canManage,
    fake,
    status,
}: {
    channels: Channel[];
    providers: Provider[];
    canManage: boolean;
    fake: boolean;
    status?: string;
}) {
    const providerLabel = (value: string) =>
        providers.find((p) => p.value === value)?.label ?? value;

    return (
        <>
            <Head title="Channels" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Channels"
                    description="Social accounts this workspace publishes to"
                />

                {status && (
                    <p className="text-sm font-medium text-green-600">
                        {status}
                    </p>
                )}

                <section className="space-y-3">
                    <h2 className="text-sm font-medium">Connected</h2>
                    {channels.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No channels connected yet.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border border-sidebar-border/70">
                            {channels.map((channel) => (
                                <li
                                    key={channel.id}
                                    className="flex items-center justify-between gap-4 p-3"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {channel.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {providerLabel(channel.provider)}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Badge
                                            variant={
                                                channel.status === 'active'
                                                    ? 'secondary'
                                                    : 'destructive'
                                            }
                                        >
                                            {statusLabel[channel.status]}
                                        </Badge>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={settings.url(channel.id)}
                                            >
                                                <Settings /> Queue slots
                                            </Link>
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {canManage && (
                    <section className="space-y-3">
                        <h2 className="text-sm font-medium">
                            Connect a channel
                            {fake && (
                                <span className="ml-2 text-xs font-normal text-muted-foreground">
                                    (fake mode: no real account is used)
                                </span>
                            )}
                        </h2>
                        <div className="flex flex-wrap gap-2">
                            {providers.map((provider) => (
                                <Form
                                    key={provider.value}
                                    {...ChannelController.connect.form({
                                        provider: provider.value,
                                    })}
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Connect {provider.label}
                                            {fake && ' (fake)'}
                                        </Button>
                                    )}
                                </Form>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}

Channels.layout = {
    breadcrumbs: [
        {
            title: 'Channels',
            href: index(),
        },
    ],
};
