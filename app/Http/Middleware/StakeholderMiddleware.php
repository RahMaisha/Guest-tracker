<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;

/**
 * Guards the stakeholder dashboard.
 *
 * Access comes from an admin-set flag on the person's staff record, not from
 * their job title — titles change and new roles get added, so the flag is what
 * decides.
 */
class StakeholderMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        if (! auth()->check()) {
            abort(403);
        }

        $user = auth()->user();

        if ($user->isAdmin()) {
            return $next($request);
        }

        $isStakeholder = Employee::where('user_id', $user->id)
            ->where('is_stakeholder', true)
            ->exists();

        if (! $isStakeholder) {
            abort(403, 'This dashboard is for stakeholders.');
        }

        return $next($request);
    }
}
