<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    protected $except = [
        '/checkout/razorpay/callback',
        '/checkout/paytm/callback',
        '/paystack/payment/callback',
        '/paystack/webhook',
        '/stripe/webhook',
        '/flutterwave/callback',
        '/flutterwave/webhook',
        '/flutterwave/app-callback',
    ];
}
