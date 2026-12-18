import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from '@/lib/i18n';
import { register } from '@/routes';

/**
 * "Work email" + Start free: opens the sign-up form with the address
 * filled in (/register?email=…). No account is created here.
 */
export function StartEmailForm() {
    const { t } = useTranslation();
    const [email, setEmail] = useState('');
    const [bad, setBad] = useState(false);

    const submit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const value = email.trim();

        if (!/^\S+@\S+\.\S+$/.test(value)) {
            setBad(true);

            return;
        }

        router.visit(register.url({ query: { email: value } }));
    };

    return (
        <form
            onSubmit={submit}
            noValidate
            action={register.url()}
            method="get"
            data-testid="start-email-form"
        >
            <label htmlFor="start-email" className="mb-2 block font-bold">
                {t('Work email')}
            </label>
            <div className="flex flex-wrap gap-2.5">
                <input
                    id="start-email"
                    name="email"
                    type="email"
                    autoComplete="email"
                    value={email}
                    onChange={(e) => {
                        setEmail(e.target.value);
                        setBad(false);
                    }}
                    aria-describedby="start-email-note"
                    aria-invalid={bad || undefined}
                    className="min-h-[54px] min-w-0 flex-[1_1_220px] rounded-lg border-2 border-navy bg-white px-4 text-navy focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-blue"
                />
                <button
                    type="submit"
                    className="min-h-[54px] rounded-lg bg-navy px-[26px] font-bold text-white hover:bg-navy/90 focus-visible:outline-blue"
                >
                    {t('Start free')}
                </button>
            </div>
            <p
                id="start-email-note"
                aria-live="polite"
                className="mt-2.5 text-small"
            >
                {bad
                    ? t(
                          'That address looks incomplete. Use the form name@company.com.',
                      )
                    : t('Next, you choose a password. No card needed.')}
            </p>
        </form>
    );
}
