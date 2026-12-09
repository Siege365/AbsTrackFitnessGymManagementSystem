<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\RefundLog;
use App\Models\SecurityThreatAlert;
use App\Models\SecurityTrafficEvent;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ThreatIntelligenceService
{
    public function __construct(protected SecurityAiService $aiService)
    {
    }

    /**
     * Analyze real ActivityLog, RefundLog, and SecurityTrafficEvent data for threats.
     */
    public function analyzeRecentTelemetry(): array
    {
        $recentLogs = ActivityLog::latest()->take(50)->get();
        $recentRefunds = RefundLog::latest()->take(30)->get();
        $recentTraffic = SecurityTrafficEvent::recentHours(24)->latest()->take(40)->get();

        $candidates = [];

        // 1. Real Brute-Force Failed Login Detection
        $failedByIp = $recentLogs
            ->where('action', 'failed_login')
            ->where('created_at', '>=', now()->subMinutes(30))
            ->groupBy('ip_address');

        foreach ($failedByIp as $ip => $events) {
            if ($events->count() >= 3) {
                $first = $events->first();
                $reputation = $this->lookupIpReputation((string) $ip);
                $candidates[] = [
                    'threat_type'   => 'brute_force',
                    'severity'      => $events->count() >= 5 ? 'high' : 'medium',
                    'title'         => "Failed Login Velocity Spike ({$ip})",
                    'description'   => "Detected {$events->count()} failed authentication attempts from IP {$ip} within 30 minutes (last target: {$first->user_name}).",
                    'source_ip'     => (string) $ip,
                    'affected_user' => (string) ($first->user_name ?? 'Unknown'),
                    'metadata'      => array_filter([
                        'failure_count' => $events->count(),
                        'abuseipdb'     => $reputation,
                    ]),
                ];
            }
        }

        // 2. Real Off-Hours Administrative Operations (11 PM - 5 AM)
        $offHoursLog = $recentLogs
            ->where('action', '!=', 'failed_login')
            ->first(function ($log) {
                if (!$log->created_at) {
                    return false;
                }
                $hour = Carbon::parse($log->created_at)->hour;
                return ($hour >= 23 || $hour < 5)
                    && in_array(strtolower((string) $log->module), ['staff', 'configuration', 'auth', 'payments', 'security'], true);
            });

        if ($offHoursLog) {
            $candidates[] = [
                'threat_type'   => 'off_hours',
                'severity'      => 'info',
                'title'         => 'Off-Hours Administrative Activity',
                'description'   => "User {$offHoursLog->user_name} executed {$offHoursLog->action} in module {$offHoursLog->module} at " . Carbon::parse($offHoursLog->created_at)->format('M d H:i:s') . '.',
                'source_ip'     => $offHoursLog->ip_address ?? '127.0.0.1',
                'affected_user' => $offHoursLog->user_name ?? 'System',
                'metadata'      => ['module' => $offHoursLog->module],
            ];
        }

        // 3. Real POS / Refund Anomaly Detection (High-value or high-frequency cashier refunds)
        $highRefund = $recentRefunds
            ->where('created_at', '>=', now()->subHours(24))
            ->first(fn ($refund) => (float) $refund->refund_amount >= 2000);

        if ($highRefund) {
            $candidates[] = [
                'threat_type'   => 'suspicious_refund',
                'severity'      => 'high',
                'title'         => 'High-Value POS Refund Alert',
                'description'   => "Refund of ₱" . number_format((float) $highRefund->refund_amount, 2) . " (Receipt: {$highRefund->receipt_number}) processed by {$highRefund->processed_by}. Verify manager authorization.",
                'source_ip'     => $highRefund->ip_address ?? 'POS Terminal',
                'affected_user' => $highRefund->processed_by ?? 'Cashier',
                'metadata'      => [
                    'receipt_number' => $highRefund->receipt_number,
                    'refund_amount'  => (float) $highRefund->refund_amount,
                ],
            ];
        }

        $refundsByStaff = $recentRefunds
            ->where('created_at', '>=', now()->subHours(24))
            ->groupBy('processed_by');

        foreach ($refundsByStaff as $staffName => $staffRefunds) {
            if (!empty($staffName) && $staffRefunds->count() >= 3) {
                $totalAmount = $staffRefunds->sum('refund_amount');
                $candidates[] = [
                    'threat_type'   => 'suspicious_refund',
                    'severity'      => 'medium',
                    'title'         => "Elevated Refund Frequency ({$staffName})",
                    'description'   => "{$staffName} processed {$staffRefunds->count()} refunds totaling ₱" . number_format((float) $totalAmount, 2) . ' in the last 24 hours.',
                    'source_ip'     => $staffRefunds->first()->ip_address ?? 'POS Terminal',
                    'affected_user' => $staffName,
                    'metadata'      => ['refund_count' => $staffRefunds->count(), 'total_amount' => (float) $totalAmount],
                ];
            }
        }

        // 4. HTTP Traffic Sensor Probe Aggregation
        $trafficByIp = $recentTraffic->groupBy('ip_address');
        foreach ($trafficByIp as $ip => $events) {
            if ($events->count() >= 2) {
                $topEvent = $events->first();
                $reputation = $this->lookupIpReputation((string) $ip);
                $candidates[] = [
                    'threat_type'   => $topEvent->threat_category,
                    'severity'      => $events->contains('severity', 'critical') ? 'critical' : 'high',
                    'title'         => "HTTP Intrusion Probes from {$ip}",
                    'description'   => "HTTP Traffic Sensor captured {$events->count()} suspicious request(s) from {$ip} (latest: {$topEvent->threat_category} on {$topEvent->path}).",
                    'source_ip'     => (string) $ip,
                    'affected_user' => $topEvent->user_name ?? 'Visitor',
                    'metadata'      => array_filter([
                        'probe_count' => $events->count(),
                        'abuseipdb'   => $reputation,
                    ]),
                ];
            }
        }

        // 5. Optional Live Gemini AI Log Correlation (if configured)
        if ($this->aiService->isLiveAiConfigured() && ($recentLogs->isNotEmpty() || $recentTraffic->isNotEmpty())) {
            $aiAlerts = $this->aiService->analyzeActivityLogsForAnomalies($recentLogs, $recentRefunds, $recentTraffic);
            foreach ($aiAlerts as $aiAlert) {
                $candidates[] = $aiAlert;
            }
        }

        // Persist deduplicated new active alerts
        $createdCount = 0;
        foreach ($candidates as $alertData) {
            $title = $alertData['title'] ?? 'Security Anomaly';
            $exists = SecurityThreatAlert::where('title', $title)
                ->where('status', 'active')
                ->exists();

            if (!$exists) {
                SecurityThreatAlert::create([
                    'threat_type'   => $alertData['threat_type'] ?? 'anomaly',
                    'severity'      => in_array($alertData['severity'] ?? 'medium', ['info', 'low', 'medium', 'high', 'critical'], true)
                        ? $alertData['severity']
                        : 'medium',
                    'title'         => $title,
                    'description'   => $alertData['description'] ?? 'Security anomaly detected.',
                    'source_ip'     => $alertData['source_ip'] ?? '127.0.0.1',
                    'affected_user' => $alertData['affected_user'] ?? 'system',
                    'metadata'      => $alertData['metadata'] ?? null,
                    'status'        => 'active',
                ]);
                $createdCount++;
            }
        }

        return [
            'new_anomalies' => $createdCount,
            'active_count'  => SecurityThreatAlert::where('status', 'active')->count(),
            'alerts'        => SecurityThreatAlert::latest()->take(12)->get(),
            'traffic'       => SecurityTrafficEvent::latest()->take(15)->get(),
        ];
    }

    /**
     * Query AbuseIPDB API for public IP threat reputation (gracefully skipped for local/LAN IPs).
     */
    public function lookupIpReputation(string $ip): ?array
    {
        $apiKey = config('services.abuseipdb.api_key');
        if (empty($apiKey)) {
            return null;
        }

        // Skip loopback (127.0.0.1, ::1) and private LAN IP ranges
        $isPublicIp = filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;

        if (!$isPublicIp) {
            return null;
        }

        return Cache::remember("abuseipdb_{$ip}", now()->addHours(6), function () use ($ip, $apiKey) {
            try {
                $response = Http::timeout(4)
                    ->withHeaders([
                        'Key'    => $apiKey,
                        'Accept' => 'application/json',
                    ])
                    ->get('https://api.abuseipdb.com/api/v2/check', [
                        'ipAddress'    => $ip,
                        'maxAgeInDays' => 30,
                    ]);

                if (!$response->successful()) {
                    return null;
                }

                $data = $response->json('data', []);
                return [
                    'confidence_score' => $data['abuseConfidenceScore'] ?? 0,
                    'country_code'     => $data['countryCode'] ?? 'Unknown',
                    'isp'              => $data['isp'] ?? 'Unknown',
                    'total_reports'    => $data['totalReports'] ?? 0,
                ];
            } catch (\Throwable $e) {
                return null;
            }
        });
    }
}

