<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Watchlist flags on a guest.
 *
 * Any staff member can raise a flag the moment something happens at the desk;
 * it sits as `pending` until an admin confirms it. That way reception can act
 * immediately without one person's judgement becoming permanent record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // null | pending | confirmed
            $table->string('blacklist_status', 20)->nullable()->after('merged_by');
            $table->text('blacklist_reason')->nullable()->after('blacklist_status');

            $table->foreignId('blacklisted_by')->nullable()->after('blacklist_reason')
                  ->constrained('users')->nullOnDelete();
            $table->timestamp('blacklisted_at')->nullable()->after('blacklisted_by');

            $table->foreignId('blacklist_confirmed_by')->nullable()->after('blacklisted_at')
                  ->constrained('users')->nullOnDelete();
            $table->timestamp('blacklist_confirmed_at')->nullable()->after('blacklist_confirmed_by');

            $table->index('blacklist_status');
        });

        Schema::table('visits', function (Blueprint $table) {
            // Reception was warned and went ahead anyway. Recorded rather than
            // hidden, so an admitted flagged guest is always traceable.
            $table->text('blacklist_ack_reason')->nullable()->after('override_reason');
            $table->foreignId('blacklist_ack_by')->nullable()->after('blacklist_ack_reason')
                  ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['blacklist_ack_by']);
            $table->dropColumn(['blacklist_ack_reason', 'blacklist_ack_by']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['blacklisted_by']);
            $table->dropForeign(['blacklist_confirmed_by']);
            $table->dropColumn([
                'blacklist_status', 'blacklist_reason',
                'blacklisted_by', 'blacklisted_at',
                'blacklist_confirmed_by', 'blacklist_confirmed_at',
            ]);
        });
    }
};
