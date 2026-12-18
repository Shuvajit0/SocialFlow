<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\Billing\PlanCatalog;
use App\Services\Marketing\PublicContent;
use App\Support\LivePlatforms;
use App\Support\Seo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public landing page. Light on purpose: no charts or heavy libraries.
 */
class HomeController extends Controller
{
    public function __invoke(PublicContent $content, PlanCatalog $catalog): Response
    {
        $faq = $content->homeFaq();

        return Inertia::render('welcome', [
            'seo' => Seo::for(
                __('Social media scheduling with approvals and AI'),
                __('Plan, write, approve and publish social media posts from one calendar. Client approvals, analytics with PDF reports, and an AI assistant that drafts posts for your review.'),
                '/',
            ),
            'faq' => $faq,
            'platforms' => LivePlatforms::all(),
            'trial' => $catalog->trial(),
        ])->withViewData('jsonLd', [...$content->homeJsonLd(), $content->faqJsonLd($faq)]);
    }
}
