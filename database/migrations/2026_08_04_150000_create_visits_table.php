<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A single guest arrival, as a first-class record.
 *
 * Until now a "visit" was either the parent client row (whose meeting fields
 * were overwritten on every new visit) or a `client_visits` note. Neither
 * could answer "who is in the building right now", carry an approval, or be
 * reported on per host.
 *
 * `status` is a plain string rather than an enum so new states can be added
 * without an ALTER on a large table. Values live on the Visit model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();

            $table->foreignId('client_id')->constrained()->cascadeOnDelete();

            // Who they came to see. Nullable for a plain visitor with no host,
            // and for historic rows whose typed name matched nobody.
            $table->foreignId('host_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('host_name_raw')->nullable();

            $table->string('status', 20)->default('pending');
            $table->string('purpose', 300)->nullable();
            $table->boolean('is_walk_in')->default(false);
            $table->unsignedSmallInteger('accompanying_count')->default(0);

            $table->date('visit_date');

            // Approval trail. Rejections and non-responses are kept.
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();

            // Presence.
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_out_by')->nullable()->constrained('users')->nullOnDelete();

            // Front desk let a guest in before the host answered. Recorded
            // rather than hidden, so exceptions are auditable.
            $table->text('override_reason')->nullable();
            $table->foreignId('overridden_by')->nullable()->constrained('users')->nullOnDelete();

            // Carried over from client_visits.
            $table->text('meeting_notes')->nullable();
            $table->text('next_step')->nullable();
            $table->date('followup_date')->nullable();
            $table->text('next_meeting_agenda')->nullable();
            $table->string('organization')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'visit_date']);
            $table->index(['host_id', 'status']);
            $table->index('visit_date');
            $table->index('check_in_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
