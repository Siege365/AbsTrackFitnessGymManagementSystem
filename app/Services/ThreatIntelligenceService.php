<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\GymPlan;
use App\Models\InventorySupply;
use App\Models\InventoryTransaction;
use App\Models\Membership;
use App\Models\MembershipPayment;
use App\Models\PaymentItem;
use App\Models\PTPayment;
use App\Models\RefundLog;
use App\Models\SecurityThreatAlert;
use App\Models\SecurityTrafficEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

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

        // 5. Insider Fraud & Silent Revenue-Leakage Reconciliation (7-day rolling window)
        foreach ($this->detectInsiderRevenueLeakage() as $insiderAlert) {
            $candidates[] = $insiderAlert;
        }

        // 6. Optional Live Gemini AI Log Correlation (if configured)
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
     * Reconcile operational changes against payment records to detect insider fraud & slow-drip revenue leakage.
     */
    protected function detectInsiderRevenueLeakage(): array
    {
        $alerts = [];
        $windowStart = now()->subDays(7);
        $staffRollup = [];

        $recordRollup = function (?int $userId, string $staffName, string $ip, float $estValue, string $reason) use (&$staffRollup) {
            $key = $userId ? "u_{$userId}" : 'n_' . strtolower(trim($staffName ?: 'unknown'));
            if (!isset($staffRollup[$key])) {
                $staffRollup[$key] = [
                    'user_id'   => $userId,
                    'name'      => $staffName ?: 'Unknown Staff',
                    'ip'        => $ip ?: '127.0.0.1',
                    'count'     => 0,
                    'est_value' => 0.0,
                    'reasons'   => [],
                ];
            }
            $staffRollup[$key]['count']++;
            $staffRollup[$key]['est_value'] += $estValue;
            $staffRollup[$key]['reasons'][] = $reason;
        };

        try {
            $planPrices = Schema::hasTable('gym_plans')
                ? GymPlan::pluck('price', 'plan_key')->map(fn ($p) => (float) $p)->all()
                : [];

            // 5A. Unpaid Membership Creation or Manual Renewal (ActivityLog vs MembershipPayment)
            if (Schema::hasTable('activity_logs') && Schema::hasTable('memberships') && Schema::hasTable('membership_payments')) {
                $memberLogs = ActivityLog::whereIn('module', ['memberships', 'membership'])
                    ->whereIn('action', ['created', 'updated', 'renewed'])
                    ->where('created_at', '>=', $windowStart)
                    ->latest()
                    ->take(40)
                    ->get();

                $unpaidMembers = [];
                foreach ($memberLogs as $log) {
                    $member = $log->subject_id ? Membership::find($log->subject_id) : null;
                    if (!$member && !empty($log->customer_name)) {
                        $member = Membership::where('name', $log->customer_name)->latest()->first();
                    }
                    if (!$member) {
                        continue;
                    }

                    // For updates, check metadata if present (renewed and created always require a payment)
                    if ($log->action === 'updated') {
                        $meta = is_array($log->metadata) ? $log->metadata : [];
                        if (!empty($meta) && !array_key_exists('due_date', $meta) && !array_key_exists('new_due_date', $meta) && !array_key_exists('plan_type', $meta)) {
                            continue;
                        }
                    }

                    $logTime = Carbon::parse($log->created_at);
                    $hasPayment = MembershipPayment::where(function ($q) use ($member) {
                            $q->where('membership_id', $member->id)
                              ->orWhere('member_name', $member->name);
                        })
                        ->whereBetween('created_at', [$logTime->copy()->subHours(24), $logTime->copy()->addHours(24)])
                        ->exists();

                    if (!$hasPayment) {
                        $est = (float) ($planPrices[$member->plan_type] ?? 600.0);
                        $unpaidMembers[$member->id] = [
                            'member' => $member->name,
                            'plan'   => $member->plan_type ?? 'Monthly',
                            'staff'  => $log->user_name ?? 'Unknown Staff',
                            'uid'    => $log->user_id,
                            'ip'     => $log->ip_address ?? '127.0.0.1',
                            'est'    => $est,
                        ];
                        $recordRollup($log->user_id, (string) ($log->user_name ?? 'Staff'), (string) ($log->ip_address ?? '127.0.0.1'), $est, "Unpaid membership {$log->action} ({$member->name})");
                    }
                }

                if (!empty($unpaidMembers)) {
                    $first = reset($unpaidMembers);
                    $totalEst = array_sum(array_column($unpaidMembers, 'est'));
                    $count = count($unpaidMembers);
                    $alerts[] = [
                        'threat_type'   => 'insider_fraud',
                        'severity'      => 'high',
                        'title'         => "Unpaid Membership Creation/Renewal ({$first['staff']})",
                        'description'   => "{$first['staff']} created or extended {$count} membership(s) (e.g., {$first['member']} — {$first['plan']}) with no matching POS MembershipPayment receipt (est. ₱" . number_format($totalEst, 2) . ' unbilled).',
                        'source_ip'     => $first['ip'],
                        'affected_user' => $first['staff'],
                        'metadata'      => [
                            'user_id'         => $first['uid'],
                            'unpaid_count'    => $count,
                            'estimated_loss'  => $totalEst,
                            'category'        => 'unpaid_membership',
                        ],
                    ];
                }
            }

            // 5B. Unpaid PT Client Creation or Manual Extension (ActivityLog vs PTPayment)
            if (Schema::hasTable('activity_logs') && Schema::hasTable('clients') && Schema::hasTable('pt_payments')) {
                $clientLogs = ActivityLog::whereIn('module', ['clients', 'client'])
                    ->whereIn('action', ['created', 'updated', 'renewed'])
                    ->where('created_at', '>=', $windowStart)
                    ->latest()
                    ->take(40)
                    ->get();

                $unpaidClients = [];
                foreach ($clientLogs as $log) {
                    $client = $log->subject_id ? Client::find($log->subject_id) : null;
                    if (!$client && !empty($log->customer_name)) {
                        $client = Client::where('name', $log->customer_name)->latest()->first();
                    }
                    if (!$client) {
                        continue;
                    }

                    if ($log->action === 'updated') {
                        $meta = is_array($log->metadata) ? $log->metadata : [];
                        if (!empty($meta) && !array_key_exists('due_date', $meta) && !array_key_exists('new_due_date', $meta) && !array_key_exists('plan_type', $meta)) {
                            continue;
                        }
                    }

                    $logTime = Carbon::parse($log->created_at);
                    $hasPayment = PTPayment::where(function ($q) use ($client) {
                            $q->where('client_id', $client->id)
                              ->orWhere('member_name', $client->name);
                        })
                        ->whereBetween('created_at', [$logTime->copy()->subHours(24), $logTime->copy()->addHours(24)])
                        ->exists();

                    if (!$hasPayment) {
                        $est = (float) ($planPrices[$client->plan_type] ?? 500.0);
                        $unpaidClients[$client->id] = [
                            'client' => $client->name,
                            'staff'  => $log->user_name ?? 'Unknown Staff',
                            'uid'    => $log->user_id,
                            'ip'     => $log->ip_address ?? '127.0.0.1',
                            'est'    => $est,
                        ];
                        $recordRollup($log->user_id, (string) ($log->user_name ?? 'Staff'), (string) ($log->ip_address ?? '127.0.0.1'), $est, "Unpaid PT client {$log->action} ({$client->name})");
                    }
                }

                if (!empty($unpaidClients)) {
                    $first = reset($unpaidClients);
                    $totalEst = array_sum(array_column($unpaidClients, 'est'));
                    $count = count($unpaidClients);
                    $alerts[] = [
                        'threat_type'   => 'insider_fraud',
                        'severity'      => 'high',
                        'title'         => "Unpaid PT Client Extension ({$first['staff']})",
                        'description'   => "{$first['staff']} added or extended {$count} PT client(s) (e.g., {$first['client']}) without a linked PTPayment receipt (est. ₱" . number_format($totalEst, 2) . ' unbilled).',
                        'source_ip'     => $first['ip'],
                        'affected_user' => $first['staff'],
                        'metadata'      => [
                            'user_id'        => $first['uid'],
                            'unpaid_count'   => $count,
                            'estimated_loss' => $totalEst,
                            'category'       => 'unpaid_client',
                        ],
                    ];
                }
            }

            // 5C. Unbilled Manual Inventory Stock-Out / Shrinkage (InventoryTransaction vs PaymentItem)
            if (Schema::hasTable('inventory_transactions') && Schema::hasTable('inventory_supplies')) {
                $stockOuts = InventoryTransaction::with('inventorySupply')
                    ->whereColumn('new_stock', '<', 'previous_stock')
                    ->where('created_at', '>=', $windowStart)
                    ->latest()
                    ->take(40)
                    ->get();

                $unbilledByStaff = [];
                foreach ($stockOuts as $tx) {
                    $txTime = Carbon::parse($tx->created_at);
                    $matchedSale = Schema::hasTable('payment_items')
                        ? PaymentItem::where('inventory_supply_id', $tx->inventory_supply_id)
                            ->whereBetween('created_at', [$txTime->copy()->subMinutes(15), $txTime->copy()->addMinutes(15)])
                            ->exists()
                        : false;

                    if (!$matchedSale) {
                        $qtyRemoved = max(1, (int) ($tx->previous_stock - $tx->new_stock));
                        $unitPrice = (float) ($tx->inventorySupply?->unit_price ?? 0);
                        $estLoss = $qtyRemoved * $unitPrice;
                        $staff = $tx->performed_by ?: 'Unknown Staff';
                        $productName = $tx->inventorySupply?->product_name ?? "Item #{$tx->inventory_supply_id}";

                        if (!isset($unbilledByStaff[$staff])) {
                            $user = User::where('name', $staff)->first();
                            $unbilledByStaff[$staff] = [
                                'user_id' => $user?->id,
                                'count'   => 0,
                                'qty'     => 0,
                                'loss'    => 0.0,
                                'sample'  => $productName,
                            ];
                        }
                        $unbilledByStaff[$staff]['count']++;
                        $unbilledByStaff[$staff]['qty'] += $qtyRemoved;
                        $unbilledByStaff[$staff]['loss'] += $estLoss;

                        $recordRollup($unbilledByStaff[$staff]['user_id'], $staff, 'POS/Inventory', $estLoss, "Unbilled stock-out ({$qtyRemoved}x {$productName})");
                    }
                }

                foreach ($unbilledByStaff as $staff => $info) {
                    $alerts[] = [
                        'threat_type'   => 'insider_fraud',
                        'severity'      => $info['loss'] >= 1000 || $info['count'] >= 3 ? 'critical' : 'high',
                        'title'         => "Unbilled Inventory Stock Deduction ({$staff})",
                        'description'   => "{$staff} manually deducted {$info['qty']} unit(s) across {$info['count']} stock-out(s) (e.g., {$info['sample']}) with no matching POS product sale (est. ₱" . number_format($info['loss'], 2) . ' shrinkage).',
                        'source_ip'     => 'Inventory Module',
                        'affected_user' => $staff,
                        'metadata'      => [
                            'user_id'        => $info['user_id'],
                            'deduction_qty'  => $info['qty'],
                            'estimated_loss' => $info['loss'],
                            'category'       => 'inventory_shrinkage',
                        ],
                    ];
                }
            }

            // 5D. Privileged or Rapid Account Creation (last 24h)
            if (Schema::hasTable('activity_logs')) {
                $staffCreations = ActivityLog::where('module', 'staff')
                    ->where('action', 'created')
                    ->where('created_at', '>=', now()->subHours(24))
                    ->latest()
                    ->get();

                if ($staffCreations->count() >= 2) {
                    $first = $staffCreations->first();
                    $alerts[] = [
                        'threat_type'   => 'insider_fraud',
                        'severity'      => 'high',
                        'title'         => 'Rapid Staff Account Creation Detected',
                        'description'   => "{$first->user_name} created {$staffCreations->count()} new staff/user account(s) within 24 hours. Confirm all newly created accounts are authorized.",
                        'source_ip'     => $first->ip_address ?? '127.0.0.1',
                        'affected_user' => $first->user_name ?? 'Admin',
                        'metadata'      => [
                            'user_id'       => $first->user_id,
                            'created_count' => $staffCreations->count(),
                            'category'      => 'account_creation',
                        ],
                    ];
                }
            }

            // 5E. Slow-Drip 7-Day Cumulative Insider Abuse Rollup (combines unpaid ops + shrinkage + 7d refunds)
            if (Schema::hasTable('refund_logs')) {
                $weeklyRefunds = RefundLog::where('created_at', '>=', $windowStart)->get();
                foreach ($weeklyRefunds as $ref) {
                    $staff = $ref->processed_by ?: 'Cashier';
                    $user = User::where('name', $staff)->first();
                    $recordRollup($user?->id, $staff, (string) ($ref->ip_address ?? 'POS Terminal'), (float) $ref->refund_amount, 'POS refund');
                }
            }

            foreach ($staffRollup as $entry) {
                if ($entry['count'] >= 2 && $entry['est_value'] >= 1500) {
                    $alerts[] = [
                        'threat_type'   => 'insider_fraud',
                        'severity'      => 'critical',
                        'title'         => "Cumulative Insider Revenue-Leakage Pattern ({$entry['name']})",
                        'description'   => "{$entry['name']} accumulated {$entry['count']} revenue-impacting anomalies over the last 7 days totaling est. ₱" . number_format($entry['est_value'], 2) . ' (' . implode(', ', array_slice(array_unique($entry['reasons']), 0, 3)) . ').',
                        'source_ip'     => $entry['ip'],
                        'affected_user' => $entry['name'],
                        'metadata'      => [
                            'user_id'        => $entry['user_id'],
                            'event_count'    => $entry['count'],
                            'estimated_loss' => $entry['est_value'],
                            'category'       => 'slow_drip_rollup',
                        ],
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Never interrupt telemetry sweep on optional table mismatch
        }

        return $alerts;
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

