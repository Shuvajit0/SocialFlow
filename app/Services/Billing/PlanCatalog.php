<?php

namespace App\Services\Billing;

/**
 * Plans as shown to people (billing page, public pricing page), built only
 * from config/plans.php (limits) and config/billing.php (prices, trial), so
 * a price or limit change there shows up everywhere without touching a page.
 */
class PlanCatalog
{
    public function __construct(protected BillingPlans $plans) {}

    /**
     * Free first, then the paid plans in display order. In limits, null =
     * unlimited (config/plans.php).
     *
     * @return array<int, array<string, mixed>>
     */
    public function cards(): array
    {
        $cards = [];
        $trialPlan = $this->trial()['plan'];

        foreach (['free', ...$this->plans->paidPlans()] as $key) {
            $plan = (array) config("plans.plans.{$key}", []);

            $cards[] = [
                'key' => $key,
                'name' => ucfirst($key),
                'trial' => $key === $trialPlan,
                'channels' => array_key_exists('max_channels', $plan) ? $plan['max_channels'] : 0,
                'members' => array_key_exists('max_members', $plan) ? $plan['max_members'] : 0,
                'clients' => array_key_exists('max_clients', $plan) ? $plan['max_clients'] : 0,
                'ai_text_credits' => (int) ($plan['ai']['text_credits'] ?? 0),
                'agent' => (bool) ($plan['agent']['enabled'] ?? false),
                'agent_token_budget' => (int) ($plan['agent']['token_budget'] ?? 0),
                'scheduled_reports' => (bool) ($plan['reports']['scheduled'] ?? false),
                'powered_by' => (bool) ($plan['reports']['powered_by'] ?? false),
                'prices' => $this->prices($key),
            ];
        }

        return $cards;
    }

    /**
     * @return array<string, array<string, mixed>|null>
     */
    protected function prices(string $key): array
    {
        $prices = [];

        foreach ($this->plans->intervals() as $interval) {
            $prices[$interval] = $key === 'free' ? null : [
                'amount' => $this->plans->displayAmount($key, $interval),
                'available' => $this->plans->priceFor($key, $interval) !== null,
            ];
        }

        // Yearly: the per-month equivalent and the saving against 12 monthly
        // payments, both computed here so the page never hard-codes them.
        $monthly = $prices['monthly']['amount'] ?? null;
        $yearly = $prices['yearly']['amount'] ?? null;

        if (isset($prices['yearly']) && is_int($yearly)) {
            $prices['yearly']['per_month'] = intdiv($yearly, 12);
            $prices['yearly']['saving_percent'] = is_int($monthly) && $monthly > 0
                ? max(0, (int) round(100 - $yearly * 100 / ($monthly * 12)))
                : 0;
        }

        return $prices;
    }

    /**
     * @return array{plan: string|null, plan_name: string|null, days: int}
     */
    public function trial(): array
    {
        $days = (int) config('billing.trial.days', 0);
        $plan = (string) config('billing.trial.plan', '');

        if ($days <= 0 || ! array_key_exists($plan, (array) config('plans.plans', []))) {
            return ['plan' => null, 'plan_name' => null, 'days' => 0];
        }

        return ['plan' => $plan, 'plan_name' => ucfirst($plan), 'days' => $days];
    }

    public function currency(): string
    {
        return $this->plans->displayCurrency();
    }
}
