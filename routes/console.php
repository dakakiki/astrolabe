<?php

use App\Support\Operations\HealthCheck;
use Illuminate\Support\Facades\Schedule;

// GeoNames publishes daily; a monthly refresh picks up new and renamed places
// without touching birth details already saved (those are frozen copies).
Schedule::command('countries:import')->monthlyOn(1, '03:15');
Schedule::command('places:import', ['--fresh'])->monthlyOn(1, '03:30')->withoutOverlapping();

// Email to astrologers (docs/spec/10, "Notifikacije"): each run sends only what
// is due and claims it first, so a missed or doubled minute sends nothing twice.
Schedule::command('notifications:send-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('notifications:send-digests')->everyMinute()->withoutOverlapping();

// The client's reminder a day before an appointment (Phase 9b, docs/spec/12), the
// same way: claimed first, sent only to a client who can use the portal.
Schedule::command('notifications:send-client-reminders')->everyMinute()->withoutOverlapping();

// The trial and the plan (docs/spec/07, B1): ended trials and plans become read-only,
// the owner's emails go once each (marked in subscription_notices), and a practice
// read-only for 90 days is scheduled for deletion. Hourly: the app already reads the
// status through the dates, so the sweep only has to catch up with them.
Schedule::command('subscriptions:sweep')->hourlyAt(7)->withoutOverlapping();

// Operations (Phase 8a): the heartbeat shows the scheduler runs (/api/v1/health),
// and the checks email the operator about failures (astrolabe.operator.email).
// --scheduled: the email is the report, so no second "Server error" for the exit code.
Schedule::call(fn () => HealthCheck::beat())->everyMinute()->name('health:heartbeat');
Schedule::command('health:check --scheduled')->everyFiveMinutes()->withoutOverlapping();

// The data lifecycle (Phase 8b): first what the retention rules no longer keep,
// then the encrypted backup — so deleted data leaves the backups as early as it can.
Schedule::command('data:prune')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('02:00')->withoutOverlapping()
    ->when(fn () => filled(config('astrolabe.backup.key')));
