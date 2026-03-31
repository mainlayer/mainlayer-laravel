<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mainlayer_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('subscriber_id');
            $table->string('wallet')->index();
            $table->string('resource_id')->index();
            $table->enum('status', ['active', 'inactive'])->default('inactive');
            $table->uuid('entitlement_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            // Ensure one subscription per subscriber/wallet/resource combination
            $table->unique(['subscriber_id', 'wallet', 'resource_id'], 'ml_subs_unique');

            // Allow bulk queries
            $table->index(['status', 'subscriber_id']);
            $table->index(['resource_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mainlayer_subscriptions');
    }
};
