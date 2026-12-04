<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The public booking page (docs/spec/12, "Javna stranica za zakazivanje"): someone who is
 * not a client yet picks a service and a time on portal.astrolabepractice.com/book/<practice>,
 * gives a name, an email address and a message, and confirms the address with an emailed
 * link or code. Only then does the practice get a new client with portal access and a
 * booking request that waits for the astrologer.
 *
 * - `booking_policies.public_page`: the owner switches the page on (Settings → Booking).
 * - `public_booking_requests`: what was asked, until the address is confirmed — a day at
 *   most (`data:prune`). Link and code are stored as hashes, as for signing in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_policies', function (Blueprint $table) {
            $table->boolean('public_page')->default(false)->after('enabled');
        });

        Schema::create('public_booking_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable();
            $table->text('client_note')->nullable();
            $table->dateTime('starts_at');
            $table->string('timezone', 64);
            $table->string('location_type', 16)->nullable();
            $table->char('token_hash', 64)->unique();
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();

            $table->index(['email', 'created_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_booking_requests');

        Schema::table('booking_policies', function (Blueprint $table) {
            $table->dropColumn('public_page');
        });
    }
};
