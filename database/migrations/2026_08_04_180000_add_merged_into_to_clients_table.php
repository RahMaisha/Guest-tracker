<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records that a guest record was merged into another.
 *
 * Merging soft-deletes the duplicate rather than destroying it, and this
 * column says where its history went — so a mistaken merge can be traced and
 * undone, and nothing is ever silently lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->foreignId('merged_into_id')->nullable()->after('deleted_at')
                  ->constrained('clients')->nullOnDelete();
            $table->timestamp('merged_at')->nullable()->after('merged_into_id');
            $table->foreignId('merged_by')->nullable()->after('merged_at')
                  ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['merged_into_id']);
            $table->dropForeign(['merged_by']);
            $table->dropColumn(['merged_into_id', 'merged_at', 'merged_by']);
        });
    }
};
