<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Support\Seo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public legal pages (templates until a lawyer reviews them), with their
 * search and social meta. The page comes from the route's `page` default.
 */
class LegalPageController extends Controller
{
    /** @var array<string, array{0: string, 1: string}> */
    public const PAGES = [
        'privacy' => ['Privacy Policy', 'How SocialFlow collects, uses and protects your data, and which processors receive it.'],
        'terms' => ['Terms of Service', 'The terms for using SocialFlow.'],
        'data-deletion' => ['Data Deletion', 'How to delete your SocialFlow account, a workspace or the data of a connected Facebook or Instagram account.'],
        'cookies' => ['Cookie Notice', 'The strictly necessary cookies SocialFlow uses.'],
    ];

    public function __invoke(Request $request): Response
    {
        $page = (string) $request->route()?->defaults['page'];
        [$title, $description] = self::PAGES[$page] ?? abort(404);

        return Inertia::render("legal/{$page}", [
            'seo' => Seo::for(__($title), __($description), '/'.$page),
        ]);
    }
}
