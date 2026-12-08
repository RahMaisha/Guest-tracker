<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Badge series.
 *
 * Visitor badges and interview badges are separate physical stock, and a
 * single "12 available" figure across both is misleading — reception finds out
 * it has run out of the series it needs while the person is standing at the
 * desk. Counts are calculated per series from here on.
 *
 * `card_number` stays globally unique, so the two series live in different
 * number blocks (visitors 1–30, interviews from 101) rather than each
 * restarting at 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_cards', function (Blueprint $table) {
            $table->string('category', 20)->default('visitor')->after('card_number');
            $table->index(['category', 'status']);
        });

        // Everything registered before this point is visitor stock.
        DB::table('id_cards')->whereNull('category')->update(['category' => 'visitor']);
    }

    public function down(): void
    {
        Schema::table('id_cards', function (Blueprint $table) {
            $table->dropIndex(['category', 'status']);
            $table->dropColumn('category');
        });
    }
};
