import LegalLayout, { ADDRESS, COMPANY, EMAIL } from '@/layouts/legal-layout';

export default function Terms() {
    return (
        <LegalLayout title="Terms of Service" updated="[DATE]">
            <p>
                These terms are an agreement between you (or the organisation
                you act for) and {COMPANY}, {ADDRESS}, for the use of
                SocialFlow. By creating an account you accept them.
            </p>

            <h2>1. The service</h2>
            <p>
                SocialFlow lets you write, schedule, approve and publish posts
                to social platforms, see analytics and use AI writing help. We
                may change features over time; we will not remove a core feature
                of a paid plan during a paid period without notice.
            </p>

            <h2>2. Your account and workspaces</h2>
            <ul>
                <li>
                    Keep your password safe; you are responsible for activity in
                    your account.
                </li>
                <li>
                    A workspace’s billing owner controls its plan, billing,
                    members and deletion, and is responsible for the members
                    they invite.
                </li>
                <li>You must be at least 16 years old.</li>
            </ul>

            <h2>3. Your content</h2>
            <p>
                You keep all rights to your posts and media. You give us the
                permission needed to store, process and publish them for you.
                You confirm you have the rights to what you publish and that it
                follows the law and each platform’s rules.
            </p>

            <h2>4. Social platforms</h2>
            <p>
                Publishing depends on each platform’s API, review and limits. We
                are not responsible for a platform’s outages, rate limits,
                policy changes or decisions about your account or posts.
            </p>

            <h2>5. AI features</h2>
            <p>
                AI output can be wrong or unsuitable. Review it before
                publishing; you are responsible for what you publish. Nothing
                written by the AI agent is published without approval.
            </p>

            <h2>6. Acceptable use</h2>
            <ul>
                <li>No spam, bulk duplicate posts or fake engagement.</li>
                <li>No unlawful, infringing, hateful or deceptive content.</li>
                <li>
                    No attempts to break, overload or reverse engineer the
                    service, or to access other workspaces.
                </li>
            </ul>

            <h2>7. Plans, payment and cancellation</h2>
            <ul>
                <li>
                    Paid plans renew monthly or yearly until cancelled; prices
                    are shown before you pay and are charged by our payment
                    provider, [PAYMENT PROVIDER].
                </li>
                <li>
                    You can cancel anytime in the billing page; the plan stays
                    until the end of the paid period. [REFUND POLICY].
                </li>
                <li>
                    If a payment fails, the paid plan stays for a grace period
                    and then the workspace moves to the Free plan; no content is
                    deleted.
                </li>
                {/* Template clause: a lawyer must review and complete it
                    (limits, notice period, what counts as resale) before
                    launch. Marketing copy is not changed by it. */}
                <li data-testid="terms-fair-use">
                    <strong>Fair use of “Unlimited” limits.</strong> Where a
                    plan lists a limit as “Unlimited” (for example channels,
                    team seats or clients), it covers the normal use of one
                    business or agency and its own clients. Automated or abusive
                    use, or reselling access to third parties, is not normal
                    use: after notice, we may ask you to reduce it or to move to
                    a suitable plan, and limit it if nothing changes. [FAIR USE
                    DETAILS: THRESHOLDS, NOTICE PERIOD AND REMEDIES — LAWYER
                    REVIEW REQUIRED].
                </li>
            </ul>

            <h2>8. Termination and deletion</h2>
            <p>
                You can delete your account or workspace at any time (see{' '}
                <a href="/data-deletion">Data Deletion</a>). We may suspend
                accounts that break these terms, with notice where possible.
            </p>

            <h2>9. Disclaimers and liability</h2>
            <p>
                The service is provided “as is”. To the extent the law allows,
                our total liability is limited to the amount you paid us in the
                12 months before the claim, and we are not liable for indirect
                or consequential losses. [JURISDICTION-SPECIFIC CONSUMER RIGHTS
                CLAUSE].
            </p>

            <h2>10. Changes to these terms</h2>
            <p>
                We will email account holders at least [30] days before material
                changes take effect.
            </p>

            <h2>11. Governing law</h2>
            <p>
                These terms are governed by the laws of [COUNTRY]; the courts of
                [CITY] have jurisdiction.
            </p>

            <h2>12. Contact</h2>
            <p>
                {COMPANY}, {ADDRESS}. {EMAIL}.
            </p>
        </LegalLayout>
    );
}
