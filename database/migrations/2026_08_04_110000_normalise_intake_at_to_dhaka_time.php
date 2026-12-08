<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Puts every `clients.intake_at` onto Dhaka wall-clock time.
 *
 * How we know which field is wrong:
 *
 *   `created_at` is written by Eloquent and never edited, so it cannot be in
 *   the future. In the production data its maximum is 2026-08-04 15:55, taken
 *   from a dump exported at 18:48 Dhaka. Reading those digits as Dhaka gives a
 *   plausible instant; reading them as UTC would put the row three hours in
 *   the future. So `created_at` digits are Dhaka wall-clock, and it is the
 *   reliable reference. Session rows (Unix epochs, timezone-independent)
 *   agree: real usage runs ~10am–6pm Dhaka.
 *
 *   `intake_at` sits exactly six hours *ahead* of `created_at` on ~82% of
 *   rows — the newest guest reads 21:54 on a record created at 15:55. Those
 *   are the mis-stamped ones, and they are shifted back.
 *
 * Rows where the two already agree are left untouched: those are correct.
 * Anything outside the six-hour cluster is also left alone — a visitor log
 * should not be rewritten on a guess.
 *
 * Runs before the visits migration so corrected values are what get copied
 * into `visits.check_in_at`.
 */
return new class extends Migration
{
    private const OFFSET_HOURS = 6;

    /** Window around +6h that counts as "mis-stamped", in hours. */
    private const MIN_AHEAD = 5.0;
    private const MAX_AHEAD = 7.0;

    public function up(): void
    {
        foreach ($this->misstamped() as $client) {
            DB::table('clients')->where('id', $client->id)->update([
                'intake_at' => \Carbon\Carbon::parse($client->intake_at)->subHours(self::OFFSET_HOURS),
            ]);
        }
    }

    /** Rows whose intake_at runs roughly six hours ahead of created_at. */
    private function misstamped()
    {
        return DB::table('clients')
            ->whereNotNull('intake_at')
            ->whereNotNull('created_at')
            ->select('id', 'intake_at', 'created_at')
            ->get()
            ->filter(function ($c) {
                $hoursAhead = \Carbon\Carbon::parse($c->created_at)
                    ->diffInMinutes(\Carbon\Carbon::parse($c->intake_at), false) / 60;

                return $hoursAhead >= self::MIN_AHEAD && $hoursAhead <= self::MAX_AHEAD;
            });
    }

    public function down(): void
    {
        // Push back the rows that now sit level with created_at, i.e. the ones
        // up() pulled down.
        $rows = DB::table('clients')
            ->whereNotNull('intake_at')
            ->whereNotNull('created_at')
            ->select('id', 'intake_at', 'created_at')
            ->get();

        foreach ($rows as $c) {
            $minutes = \Carbon\Carbon::parse($c->created_at)
                ->diffInMinutes(\Carbon\Carbon::parse($c->intake_at), false);

            if (abs($minutes) <= (self::MAX_AHEAD - self::OFFSET_HOURS) * 60) {
                DB::table('clients')->where('id', $c->id)->update([
                    'intake_at' => \Carbon\Carbon::parse($c->intake_at)->addHours(self::OFFSET_HOURS),
                ]);
            }
        }
    }
};
