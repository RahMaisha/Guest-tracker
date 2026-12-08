<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the Section 1 designation field and the Section 5 contact fields.
 *
 * This migration was previously an empty stub, with the real schema change
 * living in an untimestamped `add_contact_fields_to_clients_table.php` that
 * sorted out of order. The two are now reconciled here. The column checks
 * keep it a no-op on any database where the untimestamped version already ran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'designation')) {
                $table->string('designation')->nullable()->after('industry');
            }
            if (! Schema::hasColumn('clients', 'client_email')) {
                $table->string('client_email')->nullable()->after('next_meeting_agenda');
            }
            if (! Schema::hasColumn('clients', 'client_mobile')) {
                $table->string('client_mobile')->nullable()->after('client_email');
            }
            if (! Schema::hasColumn('clients', 'org_phone')) {
                $table->string('org_phone')->nullable()->after('client_mobile');
            }
            if (! Schema::hasColumn('clients', 'org_email')) {
                $table->string('org_email')->nullable()->after('org_phone');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn([
                'designation',
                'client_email', 'client_mobile',
                'org_phone', 'org_email',
            ]);
        });
    }
};
