<?php

use App\Models\Client;
use App\Models\Employee;
use App\Models\Visit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Moves existing history into `visits`.
 *
 * Two sources:
 *   1. Each client's intake — that arrival is the guest's first visit.
 *   2. Each `client_visits` row — every subsequent logged visit.
 *
 * Historic rows land as COMPLETED: they happened and are closed, but there is
 * no check-in/check-out timing to invent. The intake row does carry
 * `check_in_at`, because `intake_at` genuinely records when they arrived.
 *
 * `client_visits` is left in place permanently. Nothing reads from it after
 * this, but the source data behind the migration is never destroyed.
 */
return new class extends Migration
{
    private array $byLabel = [];
    private array $byName  = [];

    public function up(): void
    {
        $this->indexEmployees();

        Client::withTrashed()->orderBy('id')->chunkById(200, function ($clients) {
            foreach ($clients as $client) {
                $this->migrateIntake($client);
                $this->migrateLoggedVisits($client);
            }
        });
    }

    /**
     * Build the host lookup once. A bare name is only usable when it is
     * unique — two staff share the title "Managing Director", and matching on
     * anything ambiguous would put guests against the wrong person.
     */
    private function indexEmployees(): void
    {
        foreach (Employee::withTrashed()->get() as $employee) {
            $this->byLabel[Employee::matchKey($employee->full_label)] = $employee->id;

            $name = Employee::matchKey($employee->name);
            $this->byName[$name] = array_key_exists($name, $this->byName) ? null : $employee->id;
        }
    }

    private function resolveHost(?string $typed): ?int
    {
        if (blank($typed)) {
            return null;
        }

        $key = Employee::matchKey($typed);

        if ($id = $this->byLabel[$key] ?? $this->byName[$key] ?? null) {
            return $id;
        }

        // Client-confirmed shorthand, e.g. "Morgan sir" → Morgan Lee.
        if ($canonical = Employee::NAME_ALIASES[$key] ?? null) {
            return $this->byName[Employee::matchKey($canonical)] ?? null;
        }

        return null;
    }

    /** The intake record itself — the guest's first arrival. */
    private function migrateIntake(Client $client): void
    {
        $visitDate = $client->intake_at?->toDateString() ?? $client->created_at?->toDateString();

        if (! $visitDate) {
            return; // nothing sensible to date it by; skip rather than guess
        }

        // DB::table()->insert(), not Visit::create(). This migration runs
        // long before `visits` gains its later columns (visit_type,
        // interview_role) — but the Visit model, loaded from today's
        // codebase, now carries a default for visit_type on every new
        // instance. Visit::create() would silently try to insert that
        // column here too, and on a fresh database replaying every
        // migration from zero, it does not exist yet: "Unknown column
        // 'visit_type' in 'INSERT INTO'". The query builder touches only
        // the columns named below, so it can't reach for a column this
        // migration has never heard of.
        DB::table('visits')->insert([
            'client_id'           => $client->id,
            'host_id'             => $client->host_id ?: $this->resolveHost($client->visiting_person),
            'host_name_raw'       => $client->visiting_person,
            'status'              => Visit::COMPLETED,
            'purpose'             => $client->meeting_purpose,
            // Historic rows can't tell "nobody to visit" apart from "the field
            // was left empty" — and in this data the great majority are simply
            // blank. Claiming they were all walk-ins would be inventing facts,
            // so they migrate as "host not recorded" instead.
            'is_walk_in'          => false,
            'visit_date'          => $visitDate,
            'check_in_at'         => $client->intake_at,
            'organization'        => $client->organization,
            'meeting_notes'       => $client->meeting_notes,
            'next_step'           => $client->next_step,
            'followup_date'       => $client->followup_date,
            'next_meeting_agenda' => $client->next_meeting_agenda,
            'created_by'          => $client->created_by,
            'created_at'          => $client->created_at,
            'updated_at'          => $client->updated_at,
        ]);
    }

    /** Every visit logged after intake. */
    private function migrateLoggedVisits(Client $client): void
    {
        $rows = DB::table('client_visits')->where('client_id', $client->id)->orderBy('id')->get();

        foreach ($rows as $row) {
            // See the comment in migrateIntake() — same reason this is a
            // raw insert and not Visit::create().
            DB::table('visits')->insert([
                'client_id'           => $client->id,
                'host_id'             => $this->resolveHost($row->visiting_person),
                'host_name_raw'       => $row->visiting_person,
                'status'              => Visit::COMPLETED,
                'purpose'             => $row->meeting_purpose,
                'is_walk_in'          => false, // see migrateIntake()
                'visit_date'          => $row->visit_date,
                'organization'        => $row->organization,
                'meeting_notes'       => $row->meeting_notes,
                'next_step'           => $row->next_step,
                'followup_date'       => $row->followup_date,
                'next_meeting_agenda' => $row->next_meeting_agenda,
                'created_by'          => $row->created_by,
                'created_at'          => $row->created_at,
                'updated_at'          => $row->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        // client_visits was never touched, so unwinding is just emptying the
        // new table.
        DB::table('visits')->delete();
    }
};
