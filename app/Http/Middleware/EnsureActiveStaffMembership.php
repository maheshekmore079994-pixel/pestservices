<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveStaffMembership
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User || $user->organizations()->doesntExist()) {
            return $next($request);
        }

        $activeOrganization = $user->organizations()
            ->wherePivot('status', 'active')
            ->when($user->current_organization_id !== null, fn ($query) => $query
                ->orderByRaw('organizations.id = ? desc', [$user->current_organization_id]))
            ->first(['organizations.id']);

        if ($activeOrganization !== null) {
            if ($user->current_organization_id !== $activeOrganization->id) {
                $user->update(['current_organization_id' => $activeOrganization->id]);
            }

            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('status', 'Your staff access is inactive. Contact an administrator.');
    }
}
