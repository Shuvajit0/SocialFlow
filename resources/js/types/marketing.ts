/** App\Support\Seo::for(). */
export type Seo = {
    title: string;
    full_title: string;
    description: string;
    canonical: string;
    index: boolean;
    og: {
        type: string;
        site_name: string;
        url: string;
        title: string;
        description: string;
        image: string;
        image_width: number;
        image_height: number;
    };
    twitter: {
        card: string;
        title: string;
        description: string;
        image: string;
    };
};

export type FaqItem = { question: string; answer: string };

export type Trial = {
    plan: string | null;
    plan_name: string | null;
    days: number;
};

export type Interval = 'monthly' | 'yearly';

/** App\Services\Billing\PlanCatalog::cards(); null limits = unlimited. */
export type PlanCard = {
    key: string;
    name: string;
    trial: boolean;
    channels: number | null;
    members: number | null;
    clients: number | null;
    ai_text_credits: number;
    agent: boolean;
    agent_token_budget: number;
    scheduled_reports: boolean;
    powered_by: boolean;
    prices: Record<
        Interval,
        {
            amount: number | null;
            available: boolean;
            per_month?: number;
            saving_percent?: number;
        } | null
    >;
};

export type Platform = { key: string; label: string };
