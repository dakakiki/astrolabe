<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Freemius (docs/spec/07, B2): the license a practice pays with, the licenses we know of
 * (bought on the website and not claimed yet, too), the webhook events already taken in,
 * and the practice's payments as Freemius reports them. Freemius stays the source of
 * truth; these rows are what the app shows and matches with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->unsignedBigInteger('freemius_user_id')->nullable()->after('subscription_notices');
            // The practice's current license: one license belongs to one practice.
            $table->unsignedBigInteger('freemius_license_id')->nullable()->unique()->after('freemius_user_id');
            // "monthly" or "annual"; null on the trial or without a renewing subscription.
            $table->string('billing_cycle', 10)->nullable()->after('freemius_license_id');
            $table->timestamp('subscription_synced_at')->nullable()->after('billing_cycle');

            $table->index('freemius_user_id');
        });

        // Every license we have heard of; `workspace_id` null = bought on the website and not
        // claimed yet (pruned after `freemius.keep_days`).
        Schema::create('freemius_purchases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('license_id')->unique();
            $table->unsignedBigInteger('freemius_user_id')->nullable()->index();
            // The buyer's address at Freemius, lower case: how a website purchase finds its practice.
            $table->string('email')->nullable()->index();
            $table->string('plan', 20)->nullable();
            $table->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();
            // Freemius' own: 0 = production, 1 = sandbox.
            $table->unsignedTinyInteger('environment')->default(0);
            $table->timestamps();
        });

        // Webhook events taken in, for deduplication only: no payload is kept.
        Schema::create('freemius_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 64)->unique();
            $table->string('type', 64);
            $table->unsignedBigInteger('license_id')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();

            $table->index('received_at');
        });

        // What the practice paid AstroLabe (Settings → Plan & billing), as Freemius reports it.
        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('freemius_payment_id')->unique();
            $table->string('type', 10);
            // Freemius' amounts: the net price and the VAT on it, both positive.
            $table->decimal('gross', 10, 2);
            $table->decimal('vat', 10, 2)->default(0);
            $table->char('currency', 3);
            $table->string('plan', 20)->nullable();
            $table->string('billing_cycle', 10)->nullable();
            $table->boolean('is_renewal')->default(false);
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->index(['workspace_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('freemius_events');
        Schema::dropIfExists('freemius_purchases');

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropIndex(['freemius_user_id']);
            $table->dropUnique(['freemius_license_id']);
            $table->dropColumn(['freemius_user_id', 'freemius_license_id', 'billing_cycle', 'subscription_synced_at']);
        });
    }
};
