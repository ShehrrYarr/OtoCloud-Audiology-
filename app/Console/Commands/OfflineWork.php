<?php

namespace App\Console\Commands;

use App\Offline\Laptop;
use App\Offline\LeaveClinic;
use App\Offline\SyncProblem;
use App\Offline\SyncRunner;
use App\Offline\Updater;
use Illuminate\Console\Command;
use Throwable;

/**
 * Runs in the background on a clinic's laptop, started by the laptop program: syncs every
 * half minute while there is internet, sooner after "Sync now", and fetches updates.
 */
class OfflineWork extends Command
{
    protected $signature = 'offline:work {--once : One round, then stop}';

    protected $description = 'Laptop only: keep this laptop and the website the same';

    private const EVERY_SECONDS = 30;

    public function handle(Updater $updater, LeaveClinic $leave): int
    {
        if (! Laptop::is()) {
            $this->error('This only runs on a clinic\'s laptop.');

            return self::FAILURE;
        }

        // Started again every hour by the laptop program, so it never grows old.
        $until = time() + 3600;
        $last = hrtime(true);
        do {
            if (Laptop::get('token')) {
                $now = hrtime(true);
                Laptop::noteTime(intdiv($now - $last, 1_000_000));
                $last = $now;
                Laptop::put(['sync_requested' => false]);
                $this->round();
                if (LeaveClinic::isUnderWay()) {
                    $leave->finish();
                } else {
                    $updater->fetch();
                }
            }
            for ($i = 0; ! $this->option('once') && $i < self::EVERY_SECONDS; $i++) {
                sleep(1);
                if (Laptop::get('sync_requested')) {
                    break;
                }
            }
        } while (! $this->option('once') && time() < $until);

        return self::SUCCESS;
    }

    private function round(): void
    {
        try {
            app()->forgetScopedInstances();
            $result = app(SyncRunner::class)->run();
            $this->line("Sent {$result['sent']}, received {$result['received']}.");
        } catch (SyncProblem $e) {
            Laptop::put(['error' => ['kind' => $e->kind, 'message' => $e->getMessage()]]);
            $this->line($e->getMessage());
        } catch (Throwable $e) {
            report($e);
            Laptop::put(['error' => ['kind' => 'server', 'message' => 'The sync stopped with an error. OtoCloud tries again by itself.']]);
            $this->line('Error: '.$e->getMessage());
        }
    }
}
