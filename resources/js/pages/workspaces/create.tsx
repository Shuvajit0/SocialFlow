import { Head } from '@inertiajs/react';

// Placeholder: shown to users who don't belong to any workspace yet.
// The real "create workspace" form comes in a later step.
export default function CreateWorkspace() {
    return (
        <>
            <Head title="Create workspace" />
            <div className="flex h-full flex-1 flex-col gap-2 p-4">
                <h1 className="text-xl font-semibold">Create a workspace</h1>
                <p className="text-sm text-muted-foreground">
                    You are not a member of any workspace yet. Workspace
                    creation is coming soon.
                </p>
            </div>
        </>
    );
}

CreateWorkspace.layout = {
    breadcrumbs: [
        {
            title: 'Create workspace',
            href: '/workspaces/create',
        },
    ],
};
