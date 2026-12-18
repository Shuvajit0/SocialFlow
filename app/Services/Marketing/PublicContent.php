<?php

namespace App\Services\Marketing;

use App\Services\Billing\PlanCatalog;
use App\Support\LivePlatforms;

/**
 * Copy for the public pages that depends on config (FAQ answers, JSON-LD
 * offers). Every claim here must be true of the product today: no ratings,
 * testimonials or user counts, and platforms only when they are live.
 */
class PublicContent
{
    public function __construct(protected PlanCatalog $catalog) {}

    /**
     * @return array<int, array{question: string, answer: string}>
     */
    public function homeFaq(): array
    {
        $free = $this->card('free');
        $trial = $this->catalog->trial();
        $platforms = array_column(LivePlatforms::all(), 'label');
        $agentPlans = array_column(array_filter($this->catalog->cards(), fn (array $c) => $c['agent']), 'name');

        $faq = [];

        if ($trial['days'] > 0) {
            $faq[] = [
                'question' => __('How does the free trial work?'),
                'answer' => __('Your first workspace gets the :plan plan for :days days, without a card. When the trial ends you choose a plan, or the workspace moves to the Free plan; nothing is deleted.', [
                    'plan' => $trial['plan_name'],
                    'days' => $trial['days'],
                ]),
            ];
        }

        $faq[] = [
            'question' => __('Is there a free plan?'),
            'answer' => __('Yes. The Free plan includes :channels connected channels and :credits AI credits a month, with no time limit.', [
                'channels' => $free['channels'] ?? 0,
                'credits' => $free['ai_text_credits'] ?? 0,
            ]),
        ];

        $faq[] = [
            'question' => __('Which social networks can I connect?'),
            'answer' => $platforms === []
                ? __('Each social network has to review and approve SocialFlow before it can publish for you. Connections open one network at a time as those reviews finish, and the list appears on this page.')
                : __('Right now: :platforms. More networks open as their reviews finish.', ['platforms' => implode(', ', $platforms)]),
        ];

        $faq[] = [
            'question' => __('Can anything be published without approval?'),
            'answer' => __('Turn on approvals and posts from editors wait for an approver before they are scheduled. Drafts written by the AI agent always wait for a person to approve them, even when approvals are off.'),
        ];

        $faq[] = [
            'question' => __('Can my clients review posts?'),
            'answer' => __('Yes. Invite a client to a workspace: they see its posts and can approve them or ask for changes, and clients do not take a team seat.'),
        ];

        $faq[] = [
            'question' => __('Which languages does the AI write in?'),
            'answer' => __('The AI assistant can write and translate posts in any language, and Bangla and other scripts display correctly in posts and PDF reports. The app itself is in English for now.'),
        ];

        if ($agentPlans !== []) {
            $faq[] = [
                'question' => __('What does the AI agent do?'),
                'answer' => __('Give it a goal and a number of posts: it reads your brand profile and past results, writes drafts for your channels and sends them for approval. It never publishes on its own. Available on: :plans.', [
                    'plans' => implode(', ', $agentPlans),
                ]),
            ];
        }

        $faq[] = [
            'question' => __('Can I cancel at any time?'),
            'answer' => __('Yes. Cancel from the billing page; your plan stays until the end of the period you paid for, then the workspace moves to the Free plan with your posts kept.'),
        ];

        return $faq;
    }

    /**
     * @return array<int, array{question: string, answer: string}>
     */
    public function pricingFaq(): array
    {
        return [
            [
                'question' => __('What is a seat?'),
                'answer' => __('A seat is a team member besides the workspace owner: admins, editors and approvers. Clients have their own limit and never take a seat.'),
            ],
            [
                'question' => __('What is an AI credit?'),
                'answer' => __('One credit is about 1,000 words of AI text (prompt and answer together). Credits renew on the 1st of every month and unused credits do not carry over.'),
            ],
            [
                'question' => __('What happens if I downgrade?'),
                'answer' => __('Nothing is deleted. Channels beyond the new limit are paused until you upgrade again, and you can choose which ones stay active.'),
            ],
            [
                'question' => __('How do I pay?'),
                'answer' => __('Payments go through Stripe. Cards, invoices and tax IDs are managed in the Stripe customer portal.'),
            ],
        ];
    }

    /**
     * @param  array<int, array{question: string, answer: string}>  $faq
     * @return array<string, mixed>
     */
    public function faqJsonLd(array $faq): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $item) => [
                '@type' => 'Question',
                'name' => $item['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['answer']],
            ], $faq),
        ];
    }

    /**
     * Organization and SoftwareApplication with the configured prices. No
     * rating or review fields: there are none to show.
     *
     * @return array<int, array<string, mixed>>
     */
    public function homeJsonLd(): array
    {
        $app = (string) config('app.name');
        $url = rtrim((string) config('app.url'), '/').'/';
        $currency = strtoupper($this->catalog->currency());
        $offers = [];

        foreach ($this->catalog->cards() as $card) {
            $amount = $card['key'] === 'free' ? 0 : ($card['prices']['monthly']['amount'] ?? null);

            if (! is_int($amount)) {
                continue;
            }

            $offers[] = [
                '@type' => 'Offer',
                'name' => $card['name'],
                'price' => number_format($amount / 100, 2, '.', ''),
                'priceCurrency' => $currency,
            ];
        }

        return [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $app,
                'url' => $url,
                'logo' => rtrim((string) config('app.url'), '/').'/apple-touch-icon.png',
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => $app,
                'url' => $url,
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'offers' => $offers,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function card(string $key): array
    {
        foreach ($this->catalog->cards() as $card) {
            if ($card['key'] === $key) {
                return $card;
            }
        }

        return [];
    }
}
