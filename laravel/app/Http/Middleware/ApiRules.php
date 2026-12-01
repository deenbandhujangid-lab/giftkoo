<?php

namespace App\Http\Middleware;

use App\Exceptions\AppError;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Runs on every /api request. Two jobs:
 *
 * 1. Every change must be sent as JSON. A form on another website cannot send JSON together
 *    with our login cookie, so this (with the SameSite cookie) blocks cross-site request forgery.
 *
 * 2. MySQL returns money columns as text ("500.00"). The React pages calculate with them,
 *    so they are turned into real numbers (500) before the answer is sent.
 */
class ApiRules
{
    /** Names of money fields in API answers. */
    const MONEY = [
        'amount', 'balance', 'wallet_balance', 'balance_after', 'total', 'used', 'available_value', 'redeemed', 'voucher_amount', 'voucher_balance',
        'walletBalance', 'recharged', 'vouchersValue', 'notRedeemed', 'brandStock',
    ];

    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethod('GET') && ! $request->isJson()) {
            throw new AppError('Requests must be sent as JSON.', 415);
        }

        $response = $next($request);

        if ($response instanceof JsonResponse) {
            $data = $response->getData(true);
            if (is_array($data)) {
                array_walk_recursive($data, function (&$value, $key) {
                    if (is_string($value) && is_numeric($value) && in_array($key, self::MONEY, true)) {
                        $value = (float) $value;
                    }
                });
                $response->setData($data);
            }
        }
        return $response;
    }
}
