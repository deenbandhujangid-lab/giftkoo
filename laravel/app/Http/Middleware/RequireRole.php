<?php

namespace App\Http\Middleware;

use App\Exceptions\AppError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Protects a group of routes:  ->middleware('role:super_admin')
 * Not logged in -> 401.  Logged in with another role -> 403.
 *
 * It also sets "scopeCompany", which the shared pages (send, vouchers, templates) use:
 *   null       = super admin, works across all companies
 *   company id = a company, only ever touches its own data
 */
class RequireRole
{
    public function handle(Request $request, Closure $next, string $role)
    {
        $user = $request->user();

        // A login stops working as soon as the super admin deactivates the user or the company.
        if ($user && ! $user->canLogin()) {
            Auth::logout();
            $user = null;
        }
        if (! $user) {
            throw new AppError('Please login to continue.', 401);
        }
        if ($user->role !== $role) {
            throw new AppError('You are not allowed to do this.', 403);
        }

        $request->attributes->set('scopeCompany', $role === 'company' ? (int) $user->company_id : null);
        return $next($request);
    }
}
