import { LegalTable } from '@/components/legal/legal-table';
import LegalLayout from '@/layouts/legal-layout';

const COOKIES = [
    {
        name: 'socialflow_session',
        purpose: 'Keeps you signed in and remembers your current workspace.',
        duration: '2 hours (session)',
    },
    {
        name: 'XSRF-TOKEN',
        purpose: 'Protects forms against cross-site request forgery.',
        duration: '2 hours',
    },
    {
        name: 'remember_web_*',
        purpose: 'Only if you tick “Remember me” when signing in.',
        duration: 'Up to 400 days',
    },
    {
        name: 'appearance',
        purpose: 'Your light / dark theme choice.',
        duration: '1 year',
    },
    {
        name: 'sidebar_state',
        purpose: 'Whether the sidebar is open.',
        duration: '7 days',
    },
];

export default function Cookies() {
    return (
        <LegalLayout title="Cookie Notice" updated="[DATE]">
            <p>
                SocialFlow uses only cookies that are strictly necessary to run
                the service and remember your settings. We use no advertising,
                analytics or tracking cookies, and no third-party cookies, so we
                do not ask for consent. Stripe sets its own cookies on its
                checkout and billing pages, under Stripe’s cookie policy.
            </p>

            <LegalTable label="Cookies we use">
                <thead>
                    <tr>
                        <th className="min-w-44">Cookie</th>
                        <th className="min-w-56">Purpose</th>
                        <th className="min-w-32">Duration</th>
                    </tr>
                </thead>
                <tbody>
                    {COOKIES.map((c) => (
                        <tr key={c.name}>
                            <td>
                                <code>{c.name}</code>
                            </td>
                            <td>{c.purpose}</td>
                            <td>{c.duration}</td>
                        </tr>
                    ))}
                </tbody>
            </LegalTable>

            <p>
                We also store whether you closed the cookie notice in your
                browser’s local storage. You can delete cookies in your browser
                settings; you will then be signed out.
            </p>
        </LegalLayout>
    );
}
