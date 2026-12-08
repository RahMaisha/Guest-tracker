<?php

use Database\Seeders\EmployeeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The people a guest can come to visit.
 *
 * Until now this list lived hardcoded in two Blade templates, which had
 * already drifted apart. Moving it into the database lets admin add, remove
 * and re-title staff as the company grows, and gives a visit a real host to
 * point at instead of a typed string.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('designation')->nullable();
            $table->string('department')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();

            // Receives visit requests and can accept/reject them (CEO/VC/MD).
            $table->boolean('is_stakeholder')->default(false);

            // Someone who has left stays on the record for history, but drops
            // out of the front desk's autocomplete.
            $table->boolean('is_active')->default(true);

            // Only staff who actually sign in need a login.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'name']);
            $table->index('is_stakeholder');
        });

        // Seed here rather than leaving it to `db:seed`. The migrations that
        // follow backfill host links by matching typed names against this
        // table — if it is still empty when they run, they silently match
        // nothing and the whole backfill is a no-op.
        (new EmployeeSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
