import type { FaqItem } from '@/types/marketing';

/**
 * Questions as native <details> (no JavaScript): the first one open, a
 * heavy ink rule above it, light rules between the rest.
 */
export function FaqList({ items }: { items: FaqItem[] }) {
    return (
        <div className="flex-[2_1_480px]" data-testid="faq-list">
            {items.map((item, i) => {
                const first = i === 0;
                const last = i === items.length - 1;

                return (
                    <details
                        key={item.question}
                        open={first}
                        className={
                            first
                                ? 'border-t-2 border-foreground pt-2 pb-5'
                                : `border-t-[1.5px] border-rule py-2${last ? ' border-b-[1.5px] border-b-rule' : ''}`
                        }
                    >
                        <summary className="cursor-pointer py-3 text-lead font-bold">
                            {item.question}
                        </summary>
                        <p
                            className={
                                first ? 'max-w-[620px]' : 'mb-3 max-w-[620px]'
                            }
                        >
                            {item.answer}
                        </p>
                    </details>
                );
            })}
        </div>
    );
}
