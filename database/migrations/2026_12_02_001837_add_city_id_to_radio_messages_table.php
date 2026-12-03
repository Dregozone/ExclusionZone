<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each city has its own local radio channel next to channel 7. A message with a city belongs to
     * that city's channel; one without a city is on channel 7, as every message was before.
     */
    public function up(): void
    {
        Schema::table('radio_messages', function (Blueprint $table) {
            $table->foreignId('city_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->index(['city_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('radio_messages', function (Blueprint $table) {
            $table->dropIndex(['city_id', 'id']);
            $table->dropConstrainedForeignId('city_id');
        });
    }
};
