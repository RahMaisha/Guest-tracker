<?php

use App\Models\Client;
use App\Models\Employee;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links a guest to the staff member they came to see.
 *
 * `visiting_person` stays as the typed text — it is the historic record and
 * covers anyone not on the staff list — but `host_id` makes the relationship
 * real, which is what per-host reporting and the approval queue need.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->foreignId('host_id')->nullable()->after('visiting_person')
                  ->constrained('employees')->nullOnDelete();
        });

        $this->backfillHosts();
    }

    /**
     * Match existing free-text `visiting_person` values to staff records.
     *
     * Matching is deterministic only — full "Name — Designation" label, or a
     * bare name when that name is unambiguous. Two staff share the title
     * "Managing Director", so anything ambiguous is left unlinked rather than
     * guessed at. The typed name is preserved either way.
     */
    private function backfillHosts(): void
    {
        $byLabel = [];
        $byName  = [];

        foreach (Employee::withTrashed()->get() as $employee) {
            $byLabel[Employee::matchKey($employee->full_label)] = $employee->id;

            $name = Employee::matchKey($employee->name);
            $byName[$name] = array_key_exists($name, $byName) ? null : $employee->id;
        }

        Client::withTrashed()->whereNotNull('visiting_person')->whereNull('host_id')
            ->chunkById(200, function ($clients) use ($byLabel, $byName) {
                foreach ($clients as $client) {
                    $key = Employee::matchKey($client->visiting_person);
                    $id  = $byLabel[$key] ?? $byName[$key] ?? null;

                    // Client-confirmed shorthand, e.g. "Harper sir".
                    if (! $id && $canonical = Employee::NAME_ALIASES[$key] ?? null) {
                        $id = $byName[Employee::matchKey($canonical)] ?? null;
                    }

                    if ($id) {
                        $client->host_id = $id;
                        $client->saveQuietly();
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['host_id']);
            $table->dropColumn('host_id');
        });
    }
};
