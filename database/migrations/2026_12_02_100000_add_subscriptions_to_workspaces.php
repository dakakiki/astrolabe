<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The practice's subscription (docs/spec/07, B1): the trial, the plan, and the dates
 * that make the practice read-only. Freemius fills the paid side in B2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('plan', 20)->nullable()->after('transit_orbs');
            $table->string('subscription_status', 20)->default('trialing')->after('plan');
            $table->timestamp('trial_ends_at')->nullable()->after('subscription_status');
            $table->timestamp('current_period_ends_at')->nullable()->after('trial_ends_at');
            $table->timestamp('grace_ends_at')->nullable()->after('current_period_ends_at');
            $table->timestamp('expired_at')->nullable()->after('grace_ends_at');
            // Which trial and subscription emails already went out, so each goes once.
            $table->json('subscription_notices')->nullable()->after('expired_at');

            $table->index('subscription_status');
        });

        // Nobody pays yet: practices that already exist start their trial now.
        DB::table('workspaces')->update([
            'subscription_status' => 'trialing',
            'trial_ends_at' => now()->addDays(14),
        ]);

        // Engine runs a day during the trial, per practice (the astrologer's calendar day).
        Schema::create('workspace_calculation_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedSmallInteger('calculations')->default(0);

            $table->unique(['workspace_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_calculation_days');

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropIndex(['subscription_status']);
            $table->dropColumn([
                'plan', 'subscription_status', 'trial_ends_at', 'current_period_ends_at',
                'grace_ends_at', 'expired_at', 'subscription_notices',
            ]);
        });
    }
};
