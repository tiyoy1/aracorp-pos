<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * MFA is mandatory for owners only. The panel's "required" flag is read at route
 * registration (no user yet), so the role check has to live here instead.
 */
class RequireOwnerMultiFactor extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! Filament::auth()->user()?->hasRole('owner')) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
