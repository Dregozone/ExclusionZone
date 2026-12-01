<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Moderators can hide radio messages (recording who hid what), and players can report them to the
     * admin feedback inbox, linked back to the message.
     */
    public function up(): void
    {
        Schema::table('radio_messages', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('feedback_reports', function (Blueprint $table) {
            $table->foreignId('radio_message_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('feedback_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('radio_message_id');
        });

        Schema::table('radio_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hidden_by');
            $table->dropColumn('hidden_at');
        });
    }
};
