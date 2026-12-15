import { Form, Head } from '@inertiajs/react';
import WorkspaceController from '@/actions/App/Http/Controllers/Team/WorkspaceController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create } from '@/routes/workspaces';

export default function CreateWorkspace({
    hasWorkspace,
}: {
    hasWorkspace: boolean;
}) {
    return (
        <>
            <Head title="Create workspace" />
            <div className="flex h-full max-w-xl flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Create a workspace"
                    description={
                        hasWorkspace
                            ? 'A separate space with its own channels, posts and team, for example one per client or brand.'
                            : 'You are not a member of any workspace yet. Create one to get started.'
                    }
                />
                <Form
                    {...WorkspaceController.store.form()}
                    disableWhileProcessing
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Workspace name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    autoFocus
                                    maxLength={80}
                                    placeholder="Acme Bakery"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div>
                                <Button type="submit" disabled={processing}>
                                    Create workspace
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

CreateWorkspace.layout = {
    breadcrumbs: [{ title: 'Create workspace', href: create() }],
};
