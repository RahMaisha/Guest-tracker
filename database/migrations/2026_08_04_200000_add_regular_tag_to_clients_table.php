<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The manual half of "regular".
 *
 * The automatic half — visits in the last N days — is computed from the
 * visits table and deliberately not stored: the threshold is configurable,
 * and a stored flag would go stale the moment it changed or a guest stopped
 * coming. This column only records a deliberate decision by a person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('is_regular')->default(false)->after('blacklist_confirmed_at');
            $table->foreignId('regular_tagged_by')->nullable()->after('is_regular')
                  ->constrained('users')->nullOnDelete();
            $table->timestamp('regular_tagged_at')->nullable()->after('regular_tagged_by');

            $table->index('is_regular');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['regular_tagged_by']);
            $table->dropColumn(['is_regular', 'regular_tagged_by', 'regular_tagged_at']);
        });
    }
};
