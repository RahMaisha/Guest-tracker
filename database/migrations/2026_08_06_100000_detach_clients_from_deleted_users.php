<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stop a deleted user account taking the guest records with it.
 *
 * `clients.user_id` was created with cascadeOnDelete, and `visits.client_id`
 * cascades in turn — so removing one departed receptionist from Manage Users
 * hard-deleted every guest they had ever entered plus all of those guests'
 * visits. Not soft-deleted: the rows were gone, and the Recycle Bin never saw
 * them. That is the opposite of the standing "never delete data" instruction.
 *
 * The column becomes nullable and detaches instead, matching how `created_by`
 * and every other user reference on the record already behaves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Deliberately not reinstated. Restoring the cascade would re-arm the
        // data loss, and any client rows detached in the meantime cannot be
        // reattached to an account that no longer exists.
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }
};
