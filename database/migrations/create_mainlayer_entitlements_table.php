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
        Schema::create('mainlayer_entitlements', function (Blueprint $table) {
            $table->id();

            // SHA-256 hash of (token|resource) — never store raw tokens
            $table->string('token_hash', 64)->unique()->index();

            // Remote entitlement identifier returned by the Mainlayer API
            $table->string('entitlement_id')->nullable()->index();

            // Optional resource scope for the entitlement
            $table->string('resource')->nullable()->index();

            // Whether the entitlement was valid at the time of the API call
            $table->boolean('valid')->default(false)->index();

            // When the remote entitlement itself expires (from API)
            $table->timestamp('entitlement_expires_at')->nullable();

            // When this cached record should be considered stale
            $table->timestamp('cache_expires_at')->nullable()->index();

            // Arbitrary metadata returned by the API
            $table->json('metadata')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mainlayer_entitlements');
    }
};
