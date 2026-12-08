<?php

use App\Models\Client;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a normalized, digits-only copy of every phone number on a client so
 * that search can match across formats — 01712-345678, +8801712345678 and
 * "01712 345678" are three different strings but the same phone.
 *
 * Kept in sync automatically by the saving() hook on the Client model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('phone_index', 120)->nullable()->index()->after('phone');
        });

        // Backfill existing records.
        Client::withTrashed()->chunkById(200, function ($clients) {
            foreach ($clients as $client) {
                $client->phone_index = Client::buildPhoneIndex($client);
                $client->saveQuietly();
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex(['phone_index']);
            $table->dropColumn('phone_index');
        });
    }
};
