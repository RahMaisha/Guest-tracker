<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('visiting_person')->nullable()->after('intake_at');
            $table->string('organization')->nullable()->after('visiting_person');
            $table->string('meeting_purpose')->nullable()->after('organization');
            $table->text('meeting_notes')->nullable()->after('meeting_purpose');
            $table->text('next_step')->nullable()->after('meeting_notes');
            $table->date('followup_date')->nullable()->after('next_step');
            $table->text('next_meeting_agenda')->nullable()->after('followup_date');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn([
                'visiting_person','organization','meeting_purpose',
                'meeting_notes','next_step','followup_date','next_meeting_agenda'
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
};
