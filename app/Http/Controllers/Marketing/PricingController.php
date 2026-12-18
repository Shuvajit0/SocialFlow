<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\Billing\PlanCatalog;
use App\Services\Marketing\PublicContent;
use App\Support\Seo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public pricing: every price and limit comes from config/plans.php and
 * config/billing.php through PlanCatalog, never from the page.
 */
class PricingController extends Controller
{
    public function __invoke(Request $request, PlanCatalog $catalog, PublicContent $content): Response
    {
        $faq = $content->pricingFaq();

        return Inertia::render('pricing', [
            'seo' => Seo::for(
                __('Pricing'),
                __('Simple plans for creators, businesses and agencies. Start with a free trial, no card needed.'),
                '/pricing',
            ),
            'plans' => $catalog->cards(),
            'currency' => $catalog->currency(),
            'trial' => $catalog->trial(),
            'interval' => $request->query('interval') === 'yearly' ? 'yearly' : 'monthly',
            'faq' => $faq,
        ])->withViewData('jsonLd', [$content->faqJsonLd($faq)]);
    }
}
