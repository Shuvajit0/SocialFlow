import LegalLayout, { PRIVACY_EMAIL } from '@/layouts/legal-layout';

export default function DataDeletion() {
    return (
        <LegalLayout title="Data Deletion Instructions" updated="[DATE]">
            <p>
                You can delete your data yourself at any time. Deletion is
                immediate and cannot be undone; download your data first if you
                want a copy (Settings → Profile → “Download your data”).
            </p>

            <h2>Delete your account</h2>
            <ol className="list-decimal space-y-1 pl-5">
                <li>Sign in and open Settings → Profile.</li>
                <li>
                    If you are the billing owner of a workspace, first transfer
                    it to another owner or admin, or delete it (see below).
                </li>
                <li>
                    Click “Delete account”, enter your password and type DELETE.
                </li>
            </ol>
            <p>
                We delete your profile, memberships, notifications, passkeys,
                sessions and exports, and email you a confirmation. Posts you
                wrote in workspaces owned by others stay there without your
                name, because they belong to that workspace.
            </p>

            <h2>Delete a workspace (billing owner)</h2>
            <ol className="list-decimal space-y-1 pl-5">
                <li>Open Workspace settings → Danger zone.</li>
                <li>
                    Click “Delete workspace”, enter your password and type the
                    workspace name.
                </li>
            </ol>
            <p>
                The subscription is cancelled, and the workspace’s connected
                channels (with their access tokens), posts, media files,
                reports, analytics and AI data are deleted.
            </p>

            <h2>Facebook and Instagram</h2>
            <p>
                If you connected a Facebook Page or Instagram account, you can
                also remove SocialFlow in Facebook: Settings &amp; privacy →
                Settings → Apps and websites → SocialFlow → Remove, and choose
                to delete your data. Facebook then tells us, and we delete every
                channel you connected with that Facebook account. You get a
                confirmation code and a link to check the status of the request.
            </p>

            <h2>Other platforms</h2>
            <p>
                Disconnecting a channel in SocialFlow, or revoking our access in
                the platform’s settings, stops all access. Deleting the
                workspace or account deletes the stored data.
            </p>

            <h2>Backups and questions</h2>
            <p>
                Deleted data disappears from backups within [30] days. Invoices
                are kept as tax law requires. Questions or requests you can’t
                make yourself: {PRIVACY_EMAIL}.
            </p>
        </LegalLayout>
    );
}
