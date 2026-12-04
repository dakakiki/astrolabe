<?php

namespace App\Support\Operations;

use App\Astrology\Contracts\EphemerisEngine;
use App\Support\Backup\Backups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Whether the parts the application depends on work (docs/spec/06, "health
 * check, uključujući proveru dostupnosti ephemeris engine-a"). Each check is a
 * yes or no; why a check failed goes to the log, never into the answer.
 *
 * - database: a query answers;
 * - cache: a value can be stored and read back (sessions and the queue use the database too);
 * - engine: the ephemeris program and data files are in place;
 * - storage: the client-files directory can be written;
 * - queue: no job has waited longer than QUEUE_STUCK_SECONDS (the worker runs);
 * - scheduler: the heartbeat the scheduler writes every minute is recent (cron runs);
 * - backup (once BACKUP_KEY is set): the newest encrypted backup is younger than
 *   astrolabe.backup.max_age_hours (Phase 8b);
 * - backup_offsite (once BACKUP_OFFSITE_MARKER is set): the copy on the Storage Box
 *   was made within the same hours — deploy/bin/backup-offsite.sh touches the marker
 *   file after every successful copy (Phase 8d).
 *
 * Checks named in HEALTH_SKIP are not run and not answered (see skipped()).
 */
final class HealthCheck
{
    public const SCHEDULER_HEARTBEAT = 'health:scheduler-heartbeat';

    public const QUEUE_STUCK_SECONDS = 600;

    public const SCHEDULER_STALE_SECONDS = 180;

    public function __construct(private readonly EphemerisEngine $engine) {}

    /**
     * @return array<string, bool>
     */
    public function run(): array
    {
        $checks = [
            'database' => fn () => DB::select('select 1') !== [],
            'cache' => function () {
                $value = (string) random_int(1, PHP_INT_MAX);
                Cache::put('health:probe', $value, 60);

                return Cache::get('health:probe') === $value;
            },
            'engine' => fn () => $this->engine->available(),
            'storage' => fn () => $this->storageIsWritable(),
            'queue' => fn () => $this->queueIsMoving(),
            'scheduler' => fn () => $this->schedulerIsBeating(),
        ];

        // Only where backups are set up (BACKUP_KEY): a dev machine has none.
        if (filled(config('astrolabe.backup.key'))) {
            $checks['backup'] = fn () => $this->backupIsRecent();
        }

        // Only on the server that copies its backups away (docs/deployment.md, "Backup").
        if (filled(config('astrolabe.backup.offsite_marker'))) {
            $checks['backup_offsite'] = fn () => $this->offsiteCopyIsRecent();
        }

        $results = [];

        foreach (array_diff_key($checks, array_flip(self::skipped())) as $name => $check) {
            $results[$name] = $this->check($name, $check);
        }

        return $results;
    }

    /**
     * Checks that are off on purpose (HEALTH_SKIP), such as the engine on a
     * server waiting for the ephemeris licence.
     *
     * @return list<string>
     */
    public static function skipped(): array
    {
        return config('astrolabe.operator.health_skip', []);
    }

    /** Written by the scheduler every minute (routes/console.php). */
    public static function beat(): void
    {
        Cache::forever(self::SCHEDULER_HEARTBEAT, CarbonImmutable::now()->getTimestamp());
    }

    /**
     * @param  callable(): bool  $check
     */
    private function check(string $name, callable $check): bool
    {
        try {
            if ($check()) {
                return true;
            }

            Log::warning("Health check failed: {$name}");
        } catch (Throwable $e) {
            Log::warning("Health check failed: {$name}", ['exception' => $e::class, 'message' => $e->getMessage()]);
        }

        return false;
    }

    private function storageIsWritable(): bool
    {
        $disk = config('astrolabe.attachments.disk');

        // A bucket is checked by its provider; only a local directory can fill up or lose permissions here.
        if (config("filesystems.disks.{$disk}.driver") !== 'local') {
            return true;
        }

        $root = (string) config("filesystems.disks.{$disk}.root");

        return is_dir($root) && is_writable($root);
    }

    private function queueIsMoving(): bool
    {
        if (config('queue.default') !== 'database') {
            return true;
        }

        $table = config('queue.connections.database.table', 'jobs');

        return ! DB::table($table)
            ->whereNull('reserved_at')
            ->where('available_at', '<', CarbonImmutable::now()->getTimestamp() - self::QUEUE_STUCK_SECONDS)
            ->exists();
    }

    private function schedulerIsBeating(): bool
    {
        $last = Cache::get(self::SCHEDULER_HEARTBEAT);

        return is_int($last) && $last >= CarbonImmutable::now()->getTimestamp() - self::SCHEDULER_STALE_SECONDS;
    }

    private function backupIsRecent(): bool
    {
        $made = app(Backups::class)->latest()['created_at'] ?? null;

        return $made !== null
            && CarbonImmutable::parse($made)->greaterThan(CarbonImmutable::now()->subHours(config('astrolabe.backup.max_age_hours')));
    }

    private function offsiteCopyIsRecent(): bool
    {
        $marker = (string) config('astrolabe.backup.offsite_marker');
        clearstatcache(true, $marker);

        return is_file($marker)
            && filemtime($marker) >= CarbonImmutable::now()->subHours(config('astrolabe.backup.max_age_hours'))->getTimestamp();
    }
}
