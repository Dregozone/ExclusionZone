<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Asynchronous market listings at trade posts: a stack held in escrow for a scrip price, bought by
     * anyone at a trade post (with a delivery delay across continents), with the proceeds and any
     * returned or delivered goods collected at a trade post.
     */
    public function up(): void
    {
        Schema::create('market_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('price');
            $table->foreignId('city_id')->constrained()->restrictOnDelete();
            $table->string('continent', 60);
            $table->string('status', 16)->default('active');
            $table->timestamp('expires_at');
            $table->foreignId('buyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sold_at')->nullable();
            $table->unsignedInteger('delivery_fee')->default(0);
            $table->timestamp('deliver_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('proceeds_collected_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'item_id']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_listings');
    }
};
