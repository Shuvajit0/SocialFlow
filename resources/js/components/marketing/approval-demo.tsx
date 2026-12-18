import { useState } from 'react';
import { useTranslation } from '@/lib/i18n';

type State = 'wait' | 'ok' | 'back';

/**
 * A post waiting for approval, as an approver sees it. Clicking changes
 * the card only; nothing is sent.
 */
export function ApprovalDemo() {
    const { t } = useTranslation();
    const [state, setState] = useState<State>('wait');

    const title = {
        wait: t('Waiting for you'),
        ok: t('Approved and scheduled'),
        back: t('Changes requested'),
    }[state];

    return (
        <div
            className="flex-[1_1_420px] rounded-xl bg-card p-6"
            data-testid="approval-demo"
        >
            <div className="flex justify-between gap-4 text-small">
                <strong aria-live="polite">{title}</strong>
                <span className="text-muted-foreground">{t('Thu, 12:30')}</span>
            </div>
            <p className="my-[18px] font-display text-[26px] leading-[1.25] font-medium">
                {t(
                    'Yellow leaves? Nine times out of ten, it’s the watering can. Here’s how to tell.',
                )}
            </p>
            <p className="mb-[22px] text-small text-muted-foreground">
                {t(
                    'Drafted by the Agent for the goal “Answer plant care questions”. Going to two channels.',
                )}
            </p>
            <div className="flex flex-wrap gap-2.5">
                <button
                    type="button"
                    onClick={() => setState('ok')}
                    className="min-h-12 rounded-lg bg-foreground px-[22px] font-bold text-card"
                >
                    {state === 'ok' ? t('Approved') : t('Approve post')}
                </button>
                <button
                    type="button"
                    onClick={() => setState('back')}
                    className="min-h-12 rounded-lg border-[1.5px] border-foreground bg-card px-[22px] font-semibold text-foreground"
                >
                    {t('Ask for changes')}
                </button>
            </div>
        </div>
    );
}
