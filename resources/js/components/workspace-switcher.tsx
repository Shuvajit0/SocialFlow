import { Link, router, usePage } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown, Plus } from 'lucide-react';
import CurrentWorkspaceController from '@/actions/App/Http/Controllers/Team/CurrentWorkspaceController';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useIsMobile } from '@/hooks/use-mobile';
import { create as createWorkspace } from '@/routes/workspaces';

/**
 * Sidebar workspace switcher: lists the user's workspaces, switches the
 * current one (server-side `current_workspace_id`) and links to "create".
 */
export function WorkspaceSwitcher() {
    const { currentWorkspace, workspaces } = usePage().props;
    const { state } = useSidebar();
    const isMobile = useIsMobile();

    const select = (id: number) => {
        if (id === currentWorkspace?.id) {
            return;
        }

        router.put(CurrentWorkspaceController.update.url(), {
            workspace_id: id,
        });
    };

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            className="data-[state=open]:bg-sidebar-accent"
                            data-testid="workspace-switcher"
                            tooltip={currentWorkspace?.name ?? 'Workspaces'}
                        >
                            <Building2 />
                            <span
                                className="truncate font-medium"
                                data-testid="current-workspace-name"
                            >
                                {currentWorkspace?.name ?? 'Choose a workspace'}
                            </span>
                            <ChevronsUpDown className="ml-auto size-4" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                        align="start"
                        side={
                            !isMobile && state === 'collapsed'
                                ? 'right'
                                : 'bottom'
                        }
                    >
                        <DropdownMenuLabel className="text-xs text-muted-foreground">
                            Workspaces
                        </DropdownMenuLabel>
                        {workspaces.map((workspace) => (
                            <DropdownMenuItem
                                key={workspace.id}
                                onSelect={() => select(workspace.id)}
                                data-testid="workspace-option"
                            >
                                <span className="truncate">
                                    {workspace.name}
                                </span>
                                <span className="ml-auto text-xs text-muted-foreground capitalize">
                                    {workspace.role}
                                </span>
                                {workspace.id === currentWorkspace?.id && (
                                    <Check
                                        className="size-4"
                                        aria-label="Current workspace"
                                    />
                                )}
                            </DropdownMenuItem>
                        ))}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild>
                            <Link href={createWorkspace()}>
                                <Plus /> Create workspace
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
