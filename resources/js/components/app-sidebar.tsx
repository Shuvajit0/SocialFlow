import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Bot,
    CalendarDays,
    CheckCircle2,
    CreditCard,
    Settings2,
    FolderGit2,
    ImageIcon,
    LayoutGrid,
    PenSquare,
    Share2,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { WorkspaceSwitcher } from '@/components/workspace-switcher';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { calendar, dashboard } from '@/routes';
import { index as channelsIndex } from '@/routes/channels';
import { index as mediaIndex } from '@/routes/media';
import { index as postsIndex } from '@/routes/posts';
import { index as membersIndex } from '@/routes/members';
import { index as agentIndex } from '@/routes/agent';
import { index as approvalsIndex } from '@/routes/approvals';
import { show as billingShow } from '@/routes/billing';
import { edit as workspaceSettings } from '@/routes/workspace-settings';
import type { NavItem } from '@/types';

function useMainNavItems(): NavItem[] {
    const { currentWorkspace, pendingApprovals } = usePage().props;
    const can = currentWorkspace?.can;

    const items: (NavItem | false | undefined)[] = [
        { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
        { title: 'Posts', href: postsIndex(), icon: PenSquare },
        can?.approvePosts && {
            title: 'Needs approval',
            href: approvalsIndex(),
            icon: CheckCircle2,
            badge: pendingApprovals,
            testId: 'nav-approvals',
        },
        { title: 'Calendar', href: calendar(), icon: CalendarDays },
        can?.useAgent && {
            title: 'Agent',
            href: agentIndex(),
            icon: Bot,
            testId: 'nav-agent',
        },
        // Clients only see posts: no channels, media or team.
        can?.viewWorkspaceTools && {
            title: 'Channels',
            href: channelsIndex(),
            icon: Share2,
        },
        can?.viewWorkspaceTools && {
            title: 'Media',
            href: mediaIndex(),
            icon: ImageIcon,
        },
        can?.viewWorkspaceTools && {
            title: 'Team',
            href: membersIndex(),
            icon: Users,
        },
        can?.manageSettings && {
            title: 'Workspace settings',
            href: workspaceSettings(),
            icon: Settings2,
            testId: 'nav-workspace-settings',
        },
        // Billing: the workspace's billing owner only.
        can?.manageBilling && {
            title: 'Billing',
            href: billingShow(),
            icon: CreditCard,
            testId: 'nav-billing',
        },
    ];

    return items.filter((item): item is NavItem => !!item);
}

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const mainNavItems = useMainNavItems();

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <WorkspaceSwitcher />
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
