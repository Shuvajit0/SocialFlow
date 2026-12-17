<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe webhook signature check (HMAC over the raw body, no network). Any
 * failure, including a missing secret, is a 400 and nothing is applied.
 * (Cashier's own middleware answers 403; Stripe's docs expect a 4xx either
 * way, and 400 says "bad request" for a forged or garbled call.)
 */
class VerifyStripeSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('cashier.webhook.secret');

        if ($secret === '') {
            return response('Webhook secret is not configured.', 400);
        }

        try {
            Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret,
                (int) config('cashier.webhook.tolerance', 300),
            );
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response('Invalid signature.', 400);
        }

        return $next($request);
    }
}
