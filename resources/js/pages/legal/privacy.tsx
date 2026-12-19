import { LegalTable } from '@/components/legal/legal-table';
import LegalLayout, {
    ADDRESS,
    COMPANY,
    PRIVACY_EMAIL,
} from '@/layouts/legal-layout';

const PROCESSORS = [
    {
        name: 'OpenAI, Anthropic or Google (Gemini)',
        purpose: 'AI writing help and Agent mode',
        data: 'Only when you use an AI feature: your brief or post text, your workspace’s brand profile and example posts, and channel names. We do not store prompts or AI answers; we keep only the action, model, token counts and credits used.',
        where: 'USA',
    },
    {
        name: 'Stripe',
        purpose: 'Payments, invoices, tax',
        data: 'The billing owner’s name, email, billing address, tax ID and card (entered on Stripe’s pages; we never see the card number).',
        where: 'USA / EU',
    },
    {
        name: 'Cloudflare R2',
        purpose: 'File storage',
        data: 'Media you upload, channel avatars, PDF reports and data exports.',
        where: '[REGION]',
    },
    {
        name: 'Postmark',
        purpose: 'Email delivery',
        data: 'Your email address and the content of notification emails.',
        where: 'USA',
    },
    {
        name: 'Sentry',
        purpose: 'Error monitoring',
        data: 'Technical error details with your user ID only. Post text, AI prompts, tokens, emails and IP addresses are removed before sending.',
        where: 'USA / EU',
    },
    {
        name: '[HOSTING PROVIDER]',
        purpose: 'Servers, database, backups',
        data: 'All data stored by the service.',
        where: '[REGION]',
    },
];

export default function Privacy() {
    return (
        <LegalLayout title="Privacy Policy" updated="[DATE]">
            <p>
                This policy explains what personal data {COMPANY} (“we”, “us”),{' '}
                {ADDRESS}, collects when you use SocialFlow, why, who we share
                it with and the rights you have. We are the controller of your
                account data. For content your team puts into a workspace
                (posts, media, analytics), the workspace’s owner decides what is
                stored and we process it on their behalf.
            </p>

            <h2>1. Data we collect</h2>
            <ul>
                <li>
                    <strong>Account:</strong> name, email, password (hashed),
                    time zone, two-factor and passkey settings, notification
                    preferences.
                </li>
                <li>
                    <strong>Workspace content:</strong> posts, comments,
                    approvals, media files, brand profile, reports and the goals
                    you give the AI agent.
                </li>
                <li>
                    <strong>Connected social accounts:</strong> when you connect
                    Facebook, Instagram, LinkedIn, X, YouTube, Pinterest or
                    TikTok, we receive and store an access token (encrypted),
                    the account or page ID, name and avatar, and later the
                    metrics of the posts we publish (likes, reach, followers).
                </li>
                <li>
                    <strong>Billing:</strong> plan, subscription status and
                    invoices from Stripe.
                </li>
                <li>
                    <strong>Technical:</strong> sign-in sessions, IP address in
                    server logs (kept [14] days), error reports.
                </li>
            </ul>

            <h2>2. Why we use it (legal bases)</h2>
            <ul>
                <li>
                    To provide the service you signed up for: scheduling and
                    publishing posts, analytics, team collaboration (contract).
                </li>
                <li>To bill paid plans and meet tax duties (contract, law).</li>
                <li>
                    To keep the service secure and fix errors (legitimate
                    interest).
                </li>
                <li>
                    To send the notifications you choose; you can turn most of
                    them off in settings (contract / consent).
                </li>
            </ul>
            <p>We do not sell your data and do not use it for advertising.</p>

            <h2>3. AI features</h2>
            <p>
                AI helpers and Agent mode send text to the AI provider set for
                the service (OpenAI, Anthropic or Google Gemini) only when you
                or your team use them. The provider processes it to produce an
                answer and, under its API terms, does not use it to train
                models. We do not keep the prompt or the answer; an AI-generated
                draft is stored only if you save it. Workspace owners can turn
                AI features off.
            </p>

            <h2>4. Who we share data with</h2>
            <p>
                We use these service providers (processors), bound by data
                processing agreements:
            </p>
            <LegalTable label="Service providers">
                <thead>
                    <tr>
                        <th className="min-w-36">Provider</th>
                        <th className="min-w-40">Purpose</th>
                        <th className="min-w-56">Data</th>
                        <th className="min-w-28">Location</th>
                    </tr>
                </thead>
                <tbody>
                    {PROCESSORS.map((p) => (
                        <tr key={p.name}>
                            <td>{p.name}</td>
                            <td>{p.purpose}</td>
                            <td>{p.data}</td>
                            <td>{p.where}</td>
                        </tr>
                    ))}
                </tbody>
            </LegalTable>
            <p>
                When you publish, your post and media go to the social platform
                you chose, under that platform’s own privacy policy. Transfers
                outside your country rely on [STANDARD CONTRACTUAL CLAUSES /
                ADEQUACY DECISIONS].
            </p>

            <h2>5. How long we keep data</h2>
            <ul>
                <li>Account and workspace data: while the account exists.</li>
                <li>
                    Unused media: deleted after the period of your plan (7 or 30
                    days) unless attached to a scheduled or published post.
                </li>
                <li>
                    Agent step details: 90 days. PDF reports: 8 days. Data
                    exports: 7 days.
                </li>
                <li>
                    After deletion, backups are overwritten within [30] days.
                    Invoices are kept as tax law requires.
                </li>
            </ul>

            <h2>6. Your rights</h2>
            <p>
                You can access, correct, export and delete your data, object to
                or restrict processing, and complain to your data protection
                authority.
            </p>
            <ul>
                <li>
                    <strong>Export:</strong> Settings → Profile → “Download your
                    data” (a JSON zip).
                </li>
                <li>
                    <strong>Delete:</strong> Settings → Profile → “Delete
                    account”; a workspace owner can delete a workspace in its
                    settings. See <a href="/data-deletion">Data Deletion</a>.
                </li>
                <li>
                    Anything else: email {PRIVACY_EMAIL}. We answer within 30
                    days.
                </li>
            </ul>

            <h2>7. Security</h2>
            <p>
                Data is encrypted in transit (HTTPS) and social access tokens
                are encrypted at rest. Access is limited to staff who need it.
                Two-factor sign-in and passkeys are available.
            </p>

            <h2>8. Children</h2>
            <p>SocialFlow is not meant for anyone under 16.</p>

            <h2>9. Changes</h2>
            <p>
                We will tell account holders by email before material changes
                take effect.
            </p>

            <h2>10. Contact</h2>
            <p>
                {COMPANY}, {ADDRESS}. Privacy questions: {PRIVACY_EMAIL}. [EU /
                UK REPRESENTATIVE, IF REQUIRED].
            </p>
        </LegalLayout>
    );
}
