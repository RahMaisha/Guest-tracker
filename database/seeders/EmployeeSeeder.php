<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Seeder;

/**
 * Seeds the staff list that was previously hardcoded into the client
 * create/edit Blade templates.
 *
 * Safe to re-run: matches on name, so it will not duplicate anyone, and it
 * never overwrites edits made through the admin screens.
 */
class EmployeeSeeder extends Seeder
{
    /**
     * Titles that receive visit requests and can accept or reject them.
     * Everyone else can still be visited; they just don't get a queue.
     */
    private const STAKEHOLDER_TITLES = [
        'CEO',
        'Vice-Chairman',
        'Managing Director',
    ];

    /** Public so tooling can check this list against real data. */
    public const STAFF = [
        'Alex Carter — CEO',
        'Jordan Blake — Managing Director',
        'Priya Nair — Managing Director',
        'Sam Rivera — Events & PR Manager',
        'Taylor Reed — Operations Manager',
        'Jamie Fox — Team Secretary',
        'Morgan Lee — Sr. Manager Finance & Administration',
        'Avery Stone — Head of Accounts',
        'Quinn Ellis — Business Analyst & Reporting Manager',
        'Robin Hayes — Graphic Designer',
        'Cameron Wells — Manager Admin',
        'Sidney Park — Software Engineer',
        'Elliot Grant — Communication Manager',
        'Harper Cole — Assistant Sales Manager',
        'Rowan Pierce — Ass. Manager Inventory',
        'Devon Marsh — Legal Executive',
        'Parker Hale — Merchandiser Incharge',
        'Skyler Dunn — Social Media Executive',
        'Noel Briggs — IT Support',
        'Reese Morton — Display Centre Officer',
        'Kendall Shaw — Sr. Front Desk Officer',
        'Emerson Vale — Front Desk Officer',
        'Casey Brooks — Housekeeper',
        'Drew Foster — Housekeeper',
        // Appears in the existing visit history but was not on the original
        // hardcoded list. Full name still to be completed in Admin → Staff List.
        'Riley — Business Associate',
    ];

    public function run(): void
    {
        foreach (self::STAFF as $label) {
            ['name' => $name, 'designation' => $designation] = Employee::splitLabel($label);

            Employee::firstOrCreate(
                ['name' => $name],
                [
                    'designation'    => $designation,
                    'is_stakeholder' => in_array($designation, self::STAKEHOLDER_TITLES, true),
                    'is_active'      => true,
                ]
            );
        }
    }
}
