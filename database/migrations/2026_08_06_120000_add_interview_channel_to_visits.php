<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The interview channel.
 *
 * Candidates arrive and are logged exactly like any other guest — same desk,
 * same badge, same check-in — so reception has nothing new to learn and the
 * "in the building" count stays correct. The type tag is what pulls them out
 * into their own list and keeps recruitment traffic from being counted as
 * guest traffic.
 *
 * `interview_role` is the position they came for, which is the thing worth
 * reporting on later: how many candidates for which role, on what date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('visit_type', 20)->default('guest')->after('status');
            $table->string('interview_role', 200)->nullable()->after('visit_type');

            $table->index(['visit_type', 'visit_date']);
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex(['visit_type', 'visit_date']);
            $table->dropColumn(['visit_type', 'interview_role']);
        });
    }
};
