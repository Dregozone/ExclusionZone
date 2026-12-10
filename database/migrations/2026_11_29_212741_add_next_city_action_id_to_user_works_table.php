<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One follow-up city action a survivor can queue to start when their current loop or route ends.
     */
    public function up(): void
    {
        Schema::table('user_works', function (Blueprint $table) {
            $table->foreignId('next_city_action_id')->nullable()->after('city_action_id')->constrained('city_actions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_works', function (Blueprint $table) {
            $table->dropConstrainedForeignId('next_city_action_id');
        });
    }
};
