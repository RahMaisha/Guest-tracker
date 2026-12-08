<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visitor badge tracking.
 *
 * `id_cards` is the physical inventory, registered once by admin.
 * `id_card_issues` is the handover log — one row per time a card goes out.
 * A row with `returned_at` still null is a card currently in someone's hand,
 * which is what the board and the "still out" list are built from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('id_cards', function (Blueprint $table) {
            $table->id();
            $table->string('card_number', 50)->unique();
            $table->string('notes')->nullable();

            // active | lost | retired. Availability is *derived* from whether
            // an open issue exists, so it is never stored and cannot go stale.
            $table->string('status', 20)->default('active');

            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });

        Schema::create('id_card_issues', function (Blueprint $table) {
            $table->id();

            $table->foreignId('id_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamp('issued_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();

            // Null means the card is still out. The guest is never held up to
            // return one, so this can stay null indefinitely.
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['id_card_id', 'returned_at']);
            $table->index('returned_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('id_card_issues');
        Schema::dropIfExists('id_cards');
    }
};
