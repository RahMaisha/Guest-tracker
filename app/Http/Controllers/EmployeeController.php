<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin management of the staff list — the people a guest can be visiting.
 *
 * Staff change constantly: people join, leave, get promoted and re-titled.
 * This is the screen that keeps that current without a code change.
 */
class EmployeeController extends Controller
{
    private function rules(?Employee $employee = null): array
    {
        return [
            'name'           => 'required|string|max:200',
            'designation'    => 'nullable|string|max:200',
            'department'     => 'nullable|string|max:200',
            'email'          => 'nullable|email|max:200',
            'phone'          => 'nullable|string|max:50',
            'is_stakeholder' => 'nullable|boolean',
            'is_active'      => 'nullable|boolean',
            // A login belongs to at most one staff record — the stakeholder
            // queue and the host guard both resolve a person by user_id.
            'user_id'        => [
                'nullable',
                'exists:users,id',
                Rule::unique('employees', 'user_id')
                    ->ignore($employee?->id)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    public function index(Request $req)
    {
        $q = Employee::query()->with('user');

        if ($search = trim((string) $req->get('search'))) {
            $q->where(function ($q2) use ($search) {
                $q2->where('name', 'like', "%{$search}%")
                   ->orWhere('designation', 'like', "%{$search}%")
                   ->orWhere('department', 'like', "%{$search}%");
            });
        }

        if ($req->get('status') === 'inactive')      $q->where('is_active', false);
        elseif ($req->get('status') === 'stakeholder') $q->where('is_stakeholder', true);
        elseif ($req->get('status') !== 'all')       $q->where('is_active', true);

        $employees = $q->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.employees.index', compact('employees'));
    }

    public function create()
    {
        return view('admin.employees.create', ['users' => $this->linkableUsers()]);
    }

    public function store(Request $req)
    {
        $data = $this->normalize($req->validate($this->rules()));

        $employee = Employee::create($data);

        return redirect()->route('admin.employees.index')
            ->with('success', "{$employee->name} added to the staff list.");
    }

    public function edit(Employee $employee)
    {
        return view('admin.employees.edit', [
            'employee' => $employee,
            'users'    => $this->linkableUsers($employee),
        ]);
    }

    public function update(Request $req, Employee $employee)
    {
        $employee->update($this->normalize($req->validate($this->rules($employee))));

        return redirect()->route('admin.employees.index')
            ->with('success', "{$employee->name} updated.");
    }

    /**
     * Soft delete only. Past visits still point at this person, so the record
     * has to survive; it simply stops appearing in the front desk's picker.
     */
    public function destroy(Employee $employee)
    {
        $name = $employee->name;
        $employee->update(['is_active' => false]);
        $employee->delete();

        return redirect()->route('admin.employees.index')
            ->with('info', "$name removed from the staff list. Their visit history is kept.");
    }

    /** Quick active/inactive flip without opening the edit form. */
    public function toggle(Employee $employee)
    {
        $employee->update(['is_active' => ! $employee->is_active]);

        return back()->with('success', "{$employee->name} marked "
            . ($employee->is_active ? 'active' : 'inactive') . '.');
    }

    /**
     * Type-ahead for the front desk: a few letters of a name returns matching
     * staff so the guest's host can be picked in one keystroke or two.
     */
    public function search(Request $req)
    {
        $term = trim((string) $req->get('q'));

        if (mb_strlen($term) < 1) {
            return response()->json([]);
        }

        $matches = Employee::active()
            ->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                  ->orWhere('designation', 'like', "%{$term}%")
                  ->orWhere('department', 'like', "%{$term}%");
            })
            // Names starting with what was typed come first.
            ->orderByRaw('CASE WHEN LOWER(name) LIKE LOWER(?) THEN 0 ELSE 1 END', [$term . '%'])
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'designation', 'department']);

        return response()->json($matches->map(fn ($e) => [
            'id'          => $e->id,
            'name'        => $e->name,
            'designation' => $e->designation,
            'department'  => $e->department,
            'label'       => $e->full_label,
        ]));
    }

    /**
     * Accounts an admin can attach to a staff record: every active login not
     * already claimed by someone else.
     *
     * Without this link a stakeholder can never reach their own queue —
     * StakeholderMiddleware and VisitController::authorizeDecision both find
     * the person by employees.user_id, and nothing in the UI used to set it.
     */
    private function linkableUsers(?Employee $employee = null)
    {
        $taken = Employee::whereNotNull('user_id')
            ->when($employee, fn ($q) => $q->where('id', '!=', $employee->id))
            ->pluck('user_id');

        return User::where('is_active', true)
            ->whereNotIn('id', $taken)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    private function normalize(array $data): array
    {
        $data['is_stakeholder'] = (bool) ($data['is_stakeholder'] ?? false);
        $data['is_active']      = (bool) ($data['is_active'] ?? false);
        // An empty select posts '' — store a real null so the unique rule
        // and the stakeholder lookup both behave.
        $data['user_id']        = $data['user_id'] ?? null ?: null;

        return $data;
    }
}
