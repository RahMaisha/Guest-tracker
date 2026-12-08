<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('reminder_day_before_sent')->default(false)->after('followup_date');
            $table->boolean('reminder_due_today_sent')->default(false)->after('reminder_day_before_sent');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['reminder_day_before_sent', 'reminder_due_today_sent']);
        });
    }
};
