<?php

namespace App\Console\Commands;

use App\Models\Downtime;
use App\Models\JobMaster;
use App\Models\ProductionPlan;
use App\Services\ProductionMetricsService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class BackfillProductionPlanDowntimes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ppc:sync-downtimes {--date= : Filter by specific plan_date (YYYY-MM-DD)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill and synchronize actual downtime minutes from leader Downtime records to ProductionPlan dt_menit column';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $date = $this->option('date');
        $this->info('Starting downtime sync to ProductionPlan dt_menit' . ($date ? " for date: {$date}" : '...'));

        $query = JobMaster::whereNotNull('job_number')->with('downtimes');
        $now = Carbon::now();
        $updatedCount = 0;

        $jobs = $query->get();

        foreach ($jobs as $jm) {
            $planId = $jm->extractPlanId();
            if (!$planId) {
                continue;
            }

            $plan = ProductionPlan::find($planId);
            if (!$plan) {
                continue;
            }

            if ($date && $plan->plan_date && $plan->plan_date->toDateString() !== $date) {
                continue;
            }

            $dtSecs = 0;
            foreach ($jm->downtimes as $dt) {
                $type = strtoupper($dt->jenis_downtime ?? '');
                if (ProductionMetricsService::isExcludedDowntimeType($type)) {
                    continue;
                }
                if (!empty($dt->duration_seconds)) {
                    $dtSecs += (float) $dt->duration_seconds;
                } elseif ($dt->finish_time) {
                    $dtSecs += (float) abs(Carbon::parse($dt->finish_time)->diffInSeconds(Carbon::parse($dt->start_time)));
                } elseif ($dt->start_time) {
                    $dtSecs += (float) abs($now->diffInSeconds(Carbon::parse($dt->start_time)));
                }
            }

            $actualMinutes = (float) round($dtSecs / 60.0);
            if ($actualMinutes > 0 && (float) ($plan->dt_menit ?? 0) != $actualMinutes) {
                $plan->update(['dt_menit' => $actualMinutes]);
                $this->line("Updated Plan ID: {$plan->id} (Job: {$plan->job_no}) -> dt_menit = {$actualMinutes}");
                $updatedCount++;
            }
        }

        $this->info("Downtime sync completed successfully! Total rows updated: {$updatedCount}");
        return 0;
    }
}
