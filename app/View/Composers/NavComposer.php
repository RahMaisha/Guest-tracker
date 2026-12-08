<?php

namespace App\View\Composers;

use App\Models\Client;
use App\Models\Employee;
use App\Models\IdCard;
use Illuminate\View\View;

/**
 * Supplies the sidebar's badge counts.
 *
 * These used to be inline queries scattered through the layout, including a
 * stakeholder lookup that ran even on requests that never rendered the link.
 * Gathering them here keeps the layout free of data access and lets the
 * admin-only ones be skipped.
 *
 * Deliberately not cached: a composer already runs once per view render, and
 * the layout renders once per request, so a static memo bought nothing and
 * leaked one request's numbers into the next.
 */
class NavComposer
{
    public function compose(View $view): void
    {
        $view->with('nav', static::counts());
    }

    /** @return array{clients:int,trashed:int,cardsOut:int,duplicates:int,flagsPending:int,isStakeholder:bool} */
    public static function counts(): array
    {
        $user = auth()->user();

        return [
            'clients'  => Client::count(),
            // Only admins see the recycle bin, so only they pay for the count.
            'trashed'  => $user?->isAdmin() ? Client::onlyTrashed()->count() : 0,
            'cardsOut' => IdCard::out()->count(),
            'flagsPending' => Client::where('blacklist_status', Client::FLAG_PENDING)->count(),
            // No regulars count here on purpose: it needs a whereHas with its
            // own aggregate, and unlike cards-out or pending flags it is not
            // something anyone has to act on. Not worth a query on every page.
            // Admin-only screen, so only admins pay for the scan.
            'duplicates' => $user?->isAdmin() ? Client::duplicateGroupCount() : 0,
            'isStakeholder' => $user
                ? ($user->isAdmin() || Employee::where('user_id', $user->id)->where('is_stakeholder', true)->exists())
                : false,
        ];
    }
}
