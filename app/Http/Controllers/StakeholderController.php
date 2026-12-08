<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Visit;

/**
 * The CEO / VC / MD view: guests waiting on their decision, who is here
 * today, and who is currently in the building.
 */
class StakeholderController extends Controller
{
    public function index()
    {
        $user     = auth()->user();
        $employee = Employee::where('user_id', $user->id)->first();

        // An admin without their own staff record oversees every queue.
        $scopeToSelf = $employee && $employee->is_stakeholder;

        $pending = Visit::with(['client', 'host', 'requestedBy'])
            ->pending()
            ->when($scopeToSelf, fn ($q) => $q->forHost($employee->id))
            ->orderBy('created_at')
            ->get();

        $today = Visit::with(['client', 'host'])
            ->forDate(today())
            ->when($scopeToSelf, fn ($q) => $q->forHost($employee->id))
            ->whereIn('status', [Visit::APPROVED, Visit::CHECKED_IN, Visit::CHECKED_OUT])
            ->orderByDesc('check_in_at')
            ->get();

        $inBuilding = $today->where('status', Visit::CHECKED_IN);

        return view('stakeholder.index', compact('pending', 'today', 'inBuilding', 'employee', 'scopeToSelf'));
    }
}
