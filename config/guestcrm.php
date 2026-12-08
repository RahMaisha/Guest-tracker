<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Regular guests
    |--------------------------------------------------------------------------
    |
    | A guest is treated as a regular when staff have tagged them by hand, or
    | when they have visited at least `visits` times in the last `within_days`.
    |
    | The client wasn't certain which threshold suits the office ("5+ in 30
    | days, or every 1–2 visits a month"), so it lives here rather than being
    | baked into a query. Change the numbers and the whole app follows —
    | nothing is stored, so adjusting it re-evaluates every guest immediately.
    |
    */

    'regular' => [
        'visits'      => env('REGULAR_VISITS', 5),
        'within_days' => env('REGULAR_WITHIN_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Group companies
    |--------------------------------------------------------------------------
    |
    | The internal companies a guest or interview can be for — used as the
    | "Organization / Department" and "Company" datalists. Was hardcoded
    | separately in clients/create, clients/edit and admin/employees/_form;
    | one list here so adding a company means changing one place, not three.
    |
    */

    'organizations' => [
        'Head Office',
        'Sample Retail',
        'Sample Enterprises',
        'Sample Media',
        'Sample Tech Limited (STL)',
        'Sample Power',
        'Sample Steel',
    ],

];
