<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->date('visit_date');
            $table->string('visiting_person')->nullable();
            $table->string('organization')->nullable();
            $table->string('meeting_purpose', 300)->nullable();
            $table->text('meeting_notes')->nullable();
            $table->text('next_step')->nullable();
            $table->date('followup_date')->nullable();
            $table->text('next_meeting_agenda')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_visits');
    }
};
