<?php

namespace App\Console\Commands;

use App\Models\SecurityTrafficEvent;
use App\Services\SecurityScannerService;
use App\Services\ThreatIntelligenceService;
use Illuminate\Console\Command;

class RunSecurityMaintenance extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'security:maintenance {--prune-days=30 : Days of traffic events to retain}';

    /**
     * The console command description.
     */
    protected $description = 'Run scheduled CyberShield hardening scan, threat log sweep, and traffic log pruning.';

    /**
     * Execute the console command.
     */
    public function handle(
        SecurityScannerService $scannerService,
        ThreatIntelligenceService $threatService
    ): int {
        $scan = $scannerService->runSystemScan('Scheduled Cron');
        $analysis = $threatService->analyzeRecentTelemetry();

        $days = max(1, (int) $this->option('prune-days'));
        $pruned = SecurityTrafficEvent::where('created_at', '<', now()->subDays($days))->delete();

        $this->info("CyberShield scan complete (Health: {$scan->health_score}%, New anomalies: {$analysis['new_anomalies']}, Pruned traffic rows: {$pruned}).");

        return self::SUCCESS;
    }
}

