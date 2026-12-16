<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SecurityAiConsultation;
use App\Models\SecurityBlockedIp;
use App\Models\SecurityScan;
use App\Models\SecurityThreatAlert;
use App\Models\SecurityTrafficEvent;
use App\Models\User;
use App\Services\SecurityAiService;
use App\Services\SecurityScannerService;
use App\Services\ThreatIntelligenceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SecurityAssessmentController extends Controller
{
    public function __construct(
        protected SecurityAiService $aiService,
        protected SecurityScannerService $scannerService,
        protected ThreatIntelligenceService $threatService
    ) {
    }

    /**
     * Display the CyberShield AI Security Assessment dashboard.
     */
    public function index()
    {
        $latestScan = SecurityScan::latest()->first();
        if (!$latestScan) {
            $latestScan = $this->scannerService->runSystemScan('Initial Baseline');
        }

        $threatAlerts = SecurityThreatAlert::latest()->take(12)->get();
        $trafficEvents = SecurityTrafficEvent::latest()->take(12)->get();

        $healthScore = $latestScan->health_score;
        $activeAlertsCount = SecurityThreatAlert::where('status', 'active')->count();
        $criticalAlertsCount = SecurityThreatAlert::where('status', 'active')
            ->whereIn('severity', ['high', 'critical'])
            ->count();
        $totalAuditsCount = $latestScan->total_checks;
        $passedAuditsCount = $latestScan->passed_checks;

        $owaspData = $this->scannerService->getDynamicOwaspMatrix($latestScan);
        $owaspScore = $owaspData['score'];
        $owaspMatrix = $owaspData['items'];

        $isAiLive = $this->aiService->isLiveAiConfigured();
        $aiPolicy = $this->aiService->getPolicySummary();

        $recentSecurityLogs = ActivityLog::latest()->take(10)->get();
        $blockedIps = Schema::hasTable('security_blocked_ips')
            ? SecurityBlockedIp::where('is_active', true)->latest()->get()
            : collect();
        $currentAdminIp = request()->ip() ?? '127.0.0.1';
        // Reverse chronological -> chronological order for current user's chat stream
        $recentConsultations = SecurityAiConsultation::where('user_id', Auth::id())
            ->latest()
            ->take(10)
            ->get()
            ->reverse()
            ->values();

        return view('security.index', compact(
            'latestScan',
            'threatAlerts',
            'trafficEvents',
            'healthScore',
            'activeAlertsCount',
            'criticalAlertsCount',
            'totalAuditsCount',
            'passedAuditsCount',
            'owaspScore',
            'recentSecurityLogs',
            'blockedIps',
            'currentAdminIp',
            'recentConsultations',
            'owaspMatrix',
            'isAiLive',
            'aiPolicy'
        ));
    }

    /**
     * REST API: Return aggregated live overview telemetry for all 4 sub-modules (used by real-time polling).
     */
    public function overview(Request $request)
    {
        $latestScan = SecurityScan::latest()->first() ?? $this->scannerService->runSystemScan();
        $owaspData = $this->scannerService->getDynamicOwaspMatrix($latestScan);
        $activeAlertsCount = SecurityThreatAlert::where('status', 'active')->count();
        $blockedIps = Schema::hasTable('security_blocked_ips')
            ? SecurityBlockedIp::where('is_active', true)->latest()->get()
            : collect();

        $recentLogs = ActivityLog::latest()->take(10)->get()->map(fn ($log) => [
            'id'         => $log->id,
            'user_name'  => $log->user_name ?? 'System',
            'ip_address' => $log->ip_address ?? '127.0.0.1',
            'action'     => $log->action ?? 'event',
            'module'     => $log->module ?? 'system',
            'time_label' => $log->created_at ? $log->created_at->format('h:i A') : '--:--',
        ]);

        return response()->json([
            'success'          => true,
            'server_time'      => now()->format('h:i:s A'),
            'current_admin_ip' => $request->ip() ?? '127.0.0.1',
            'kpis'             => [
                'health_score'  => $latestScan->health_score,
                'passed_checks' => $latestScan->passed_checks,
                'total_checks'  => $latestScan->total_checks,
                'active_alerts' => $activeAlertsCount,
                'owasp_score'   => $owaspData['score'],
                'ai_engine'     => $this->aiService->isLiveAiConfigured() ? 'gemini' : 'heuristic',
            ],
            'scan'        => $latestScan,
            'alerts'      => SecurityThreatAlert::latest()->take(12)->get(),
            'traffic'     => SecurityTrafficEvent::latest()->take(12)->get(),
            'recent_logs' => $recentLogs,
            'blocked_ips' => $blockedIps,
            'owasp'       => $owaspData,
        ]);
    }

    /**
     * Sub-Module 1 API: Run an on-demand system security & CVE scan.
     */
    public function runScan(Request $request)
    {
        $scan = $this->scannerService->runSystemScan(Auth::user()?->name ?? 'API Token');
        $owaspData = $this->scannerService->getDynamicOwaspMatrix($scan);

        ActivityLog::log(
            'security_scan',
            'security',
            "Executed CyberShield system & CVE scan (Health: {$scan->health_score}%, OWASP: {$owaspData['score']}%)"
        );

        return response()->json([
            'success'     => true,
            'message'     => 'System hardening and CVE dependency scan completed.',
            'scan'        => $scan,
            'owasp'       => $owaspData,
            'owasp_score' => $owaspData['score'],
        ]);
    }

    /**
     * Sub-Module 2 API: Run real telemetry & AI anomaly analysis across logs, refunds & HTTP traffic.
     */
    public function analyzeLogs(Request $request)
    {
        $analysis = $this->threatService->analyzeRecentTelemetry();
        $latestScan = SecurityScan::latest()->first();
        $owaspData = $this->scannerService->getDynamicOwaspMatrix($latestScan);

        ActivityLog::log(
            'threat_analysis',
            'security',
            "Ran CyberShield threat intelligence sweep ({$analysis['new_anomalies']} new anomaly event(s) detected)"
        );

        return response()->json([
            'success'       => true,
            'message'       => "Telemetry & threat analysis finished. {$analysis['new_anomalies']} new anomaly event(s) detected.",
            'new_anomalies' => $analysis['new_anomalies'],
            'active_count'  => $analysis['active_count'],
            'alerts'        => $analysis['alerts'],
            'traffic'       => $analysis['traffic'],
            'owasp_score'   => $owaspData['score'],
        ]);
    }

    /**
     * Sub-Module 2 API: Mark an alert as resolved, investigating, or dismissed.
     */
    public function resolveAlert(Request $request, $id)
    {
        $alert = SecurityThreatAlert::findOrFail($id);

        $validated = $request->validate([
            'status'           => 'required|in:resolved,dismissed,investigating',
            'resolution_notes' => 'nullable|string|max:500',
        ]);

        $alert->update([
            'status'           => $validated['status'],
            'resolution_notes' => $validated['resolution_notes'] ?? null,
            'resolved_by'      => Auth::user()?->name ?? 'Security Manager',
            'resolved_at'      => $validated['status'] === 'investigating' ? null : now(),
        ]);

        ActivityLog::log(
            'alert_' . $validated['status'],
            'security',
            "Updated threat alert '{$alert->title}' to {$validated['status']}",
            null,
            null,
            $alert
        );

        $activeCount = SecurityThreatAlert::where('status', 'active')->count();
        $owaspData = $this->scannerService->getDynamicOwaspMatrix();

        return response()->json([
            'success'      => true,
            'message'      => "Alert marked as {$validated['status']}.",
            'alert'        => $alert,
            'active_count' => $activeCount,
            'owasp_score'  => $owaspData['score'],
        ]);
    }

    /**
     * Sub-Module 3 API: Fetch live calculated OWASP Top 10 Matrix.
     */
    public function getOwasp()
    {
        $owaspData = $this->scannerService->getDynamicOwaspMatrix();

        return response()->json([
            'success' => true,
            'score'   => $owaspData['score'],
            'items'   => $owaspData['items'],
        ]);
    }

    /**
     * Sub-Module 4 API: AI Security Advisor consultation with live system context.
     */
    public function askAdvisor(Request $request)
    {
        $validTopics = implode(',', array_keys(config('cybershield_ai.topics', ['general' => []])));
        $request->validate([
            'query' => 'required|string|max:1000',
            'topic' => "nullable|string|in:{$validTopics}",
        ]);

        $query = trim($request->input('query'));
        $topic = $request->input('topic', 'general') ?: 'general';
        $user = Auth::user();

        $latestScan = SecurityScan::latest()->first();
        $owaspData = $this->scannerService->getDynamicOwaspMatrix($latestScan);
        $activeAlerts = SecurityThreatAlert::where('status', 'active')->get();

        $flaggedChecks = collect($latestScan?->results ?? [])
            ->filter(fn ($item) => ($item['status'] ?? 'pass') !== 'pass')
            ->map(fn ($item) => ($item['title'] ?? 'Check') . ': ' . ($item['detail'] ?? ''))
            ->values()
            ->all();

        $conversationHistory = SecurityAiConsultation::where('user_id', $user?->id)
            ->latest()
            ->take((int) config('cybershield_ai.gemini.max_history_turns', 5))
            ->get()
            ->reverse()
            ->map(fn ($row) => [
                'query'       => $row->query,
                'ai_response' => $row->ai_response,
            ])
            ->values()
            ->all();

        $context = [
            'health_score'         => $latestScan?->health_score ?? 90,
            'total_checks'         => $latestScan?->total_checks ?? 0,
            'passed_checks'        => $latestScan?->passed_checks ?? 0,
            'owasp_score'          => $owaspData['score'],
            'active_alerts'        => $activeAlerts->count(),
            'active_alert_titles'  => $activeAlerts->pluck('title')->take(5)->all(),
            'flagged_checks'       => $flaggedChecks,
            'conversation_history' => $conversationHistory,
            'topic'                => $topic,
        ];

        $aiResponseData = $this->aiService->consultAdvisor($query, $context);

        if (($aiResponseData['source'] ?? '') === 'policy_guard') {
            ActivityLog::log(
                'ai_policy_guard',
                'security',
                'CyberShield AI blocked a disallowed offensive or bypass prompt'
            );

            return response()->json([
                'success'      => true,
                'blocked'      => true,
                'engine'       => 'policy_guard',
                'consultation' => [
                    'topic'             => $topic,
                    'query'             => $query,
                    'ai_response'       => $aiResponseData['text'],
                    'suggested_actions' => $aiResponseData['actions'] ?? [],
                ],
            ]);
        }

        $consultation = SecurityAiConsultation::create([
            'user_id'           => $user?->id,
            'user_name'         => $user?->name ?? 'Security Manager',
            'topic'             => $topic,
            'query'             => $query,
            'ai_response'       => $aiResponseData['text'],
            'suggested_actions' => $aiResponseData['actions'] ?? [],
        ]);

        return response()->json([
            'success'      => true,
            'blocked'      => false,
            'consultation' => $consultation,
            'engine'       => $aiResponseData['source'] ?? 'heuristic',
        ]);
    }

    /**
     * Sub-Module 4 API: Return active AI role, constraints, and topic policy metadata.
     */
    public function getAdvisorPolicy()
    {
        return response()->json([
            'success' => true,
            'policy'  => $this->aiService->getPolicySummary(),
        ]);
    }

    /**
     * Sub-Module 4 API: Clear persisted AI Advisor chat history for current user.
     */
    public function clearAdvisorHistory()
    {
        $deleted = SecurityAiConsultation::where('user_id', Auth::id())->delete();

        ActivityLog::log(
            'clear_ai_history',
            'security',
            "Cleared {$deleted} personal AI Security Advisor consultation(s)"
        );

        return response()->json([
            'success' => true,
            'message' => 'AI Advisor consultation history cleared.',
        ]);
    }

    /**
     * Export Executive Security Audit Report (PDF).
     */
    public function exportPdfReport()
    {
        $scan = SecurityScan::latest()->first() ?? $this->scannerService->runSystemScan();
        $threatAlerts = SecurityThreatAlert::latest()->take(12)->get();
        $trafficEvents = SecurityTrafficEvent::latest()->take(10)->get();
        $owaspData = $this->scannerService->getDynamicOwaspMatrix($scan);
        $owaspMatrix = $owaspData['items'];
        $owaspScore = $owaspData['score'];
        $activeAlertsCount = SecurityThreatAlert::where('status', 'active')->count();
        $passedCount = $scan->passed_checks ?? 0;
        $totalCount = $scan->total_checks ?? 0;
        $generatedAt = now()->format('F d, Y - h:i A');
        $generatedBy = Auth::user()?->name ?? 'Security Manager';

        $pdf = Pdf::loadView('security.pdf.audit-report', compact(
            'scan',
            'threatAlerts',
            'trafficEvents',
            'owaspMatrix',
            'owaspScore',
            'activeAlertsCount',
            'passedCount',
            'totalCount',
            'generatedAt',
            'generatedBy'
        ))->setPaper('a4', 'portrait');

        return $pdf->download('AbsTrack-Security-Audit-Report-' . now()->format('Y-m-d') . '.pdf');
    }

    /**
     * Full HTTP Traffic Sensor Log Viewer API (paginated & filterable).
     */
    public function getTrafficLogs(Request $request)
    {
        $query = SecurityTrafficEvent::latest();

        if ($category = trim((string) $request->query('category', ''))) {
            $query->where('threat_category', $category);
        }

        if ($severity = trim((string) $request->query('severity', ''))) {
            $query->where('severity', $severity);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('ip_address', 'like', "%{$search}%")
                  ->orWhere('path', 'like', "%{$search}%")
                  ->orWhere('payload_snippet', 'like', "%{$search}%")
                  ->orWhere('user_agent', 'like', "%{$search}%")
                  ->orWhere('user_name', 'like', "%{$search}%");
            });
        }

        $perPage = min(50, max(10, (int) $request->query('per_page', 20)));
        $events = $query->paginate($perPage);

        return response()->json([
            'success'          => true,
            'current_admin_ip' => $request->ip() ?? '127.0.0.1',
            'blocked_ips'      => Schema::hasTable('security_blocked_ips')
                ? SecurityBlockedIp::where('is_active', true)->pluck('ip_address')->all()
                : [],
            'events'           => $events,
        ]);
    }

    /**
     * Active Defense Countermeasure: Block an attacker IP address.
     */
    public function blockIp(Request $request)
    {
        $validated = $request->validate([
            'ip_address' => ['required', 'ip'],
            'reason'     => ['nullable', 'string', 'max:255'],
        ]);

        $targetIp = $validated['ip_address'];
        $adminIp = $request->ip() ?? '127.0.0.1';

        if ($targetIp === $adminIp) {
            return response()->json([
                'success' => false,
                'message' => 'Self-lockout protection: you cannot block your own current admin IP address.',
            ], 422);
        }

        $record = SecurityBlockedIp::updateOrCreate(
            ['ip_address' => $targetIp],
            [
                'reason'     => $validated['reason'] ?? 'Blocked via CyberShield Active Defense',
                'blocked_by' => Auth::user()?->name ?? 'Security Manager',
                'is_active'  => true,
                'expires_at' => null,
            ]
        );

        SecurityBlockedIp::clearCache();

        ActivityLog::log(
            'ip_blocked',
            'security',
            "Blocked IP {$targetIp} via CyberShield Active Defense (" . ($record->reason ?? 'manual block') . ')'
        );

        return response()->json([
            'success'     => true,
            'message'     => "IP {$targetIp} is now actively blocked (HTTP 403).",
            'blocked_ip'  => $record,
            'blocked_ips' => SecurityBlockedIp::where('is_active', true)->latest()->get(),
        ]);
    }

    /**
     * Active Defense Countermeasure: Unblock a previously blocked IP address.
     */
    public function unblockIp(int $id)
    {
        $record = SecurityBlockedIp::findOrFail($id);
        $ip = $record->ip_address;
        $record->delete();

        SecurityBlockedIp::clearCache();

        ActivityLog::log(
            'ip_unblocked',
            'security',
            "Unblocked IP {$ip} via CyberShield Active Defense"
        );

        return response()->json([
            'success'     => true,
            'message'     => "IP {$ip} has been unblocked.",
            'blocked_ips' => SecurityBlockedIp::where('is_active', true)->latest()->get(),
        ]);
    }

    /**
     * Active Defense Countermeasure: Terminate active sessions for a compromised/rogue account.
     */
    public function kickUserSessions(Request $request)
    {
        $validated = $request->validate([
            'user_id'    => ['nullable', 'integer', 'exists:users,id'],
            'user_query' => ['nullable', 'string', 'max:255'],
        ]);

        $targetUser = $this->resolveCountermeasureUser($validated['user_id'] ?? null, $validated['user_query'] ?? null);
        if (!$targetUser) {
            return response()->json([
                'success' => false,
                'message' => 'Could not locate a matching user account to revoke sessions for.',
            ], 404);
        }

        $kicked = 0;
        if (Schema::hasTable('sessions')) {
            $query = DB::table('sessions')->where('user_id', $targetUser->id);
            if ($targetUser->id === Auth::id()) {
                $query->where('id', '!=', $request->session()->getId());
            }
            $kicked = $query->delete();
        }

        // Rotate remember_token so "Remember Me" cookies cannot silently re-authenticate the kicked attacker
        $targetUser->setRememberToken(Str::random(60));
        $targetUser->save();

        ActivityLog::log(
            'sessions_revoked',
            'security',
            "Revoked {$kicked} active session(s) for {$targetUser->name} ({$targetUser->email})",
            null,
            null,
            $targetUser
        );

        return response()->json([
            'success' => true,
            'message' => "Terminated {$kicked} active session(s) for {$targetUser->name}.",
            'kicked'  => $kicked,
        ]);
    }

    /**
     * Active Defense Countermeasure: Suspend a staff account and terminate all active sessions.
     */
    public function suspendUser(Request $request)
    {
        $validated = $request->validate([
            'user_id'    => ['nullable', 'integer', 'exists:users,id'],
            'user_query' => ['nullable', 'string', 'max:255'],
        ]);

        $targetUser = $this->resolveCountermeasureUser($validated['user_id'] ?? null, $validated['user_query'] ?? null);
        if (!$targetUser) {
            return response()->json([
                'success' => false,
                'message' => 'Could not locate a matching user account to suspend.',
            ], 404);
        }

        if ($targetUser->id === Auth::id()) {
            return response()->json([
                'success' => false,
                'message' => 'Self-lockout protection: you cannot suspend your own active account.',
            ], 422);
        }

        $targetUser->status = 'inactive';
        $targetUser->setRememberToken(Str::random(60));
        $targetUser->save();

        $kicked = 0;
        if (Schema::hasTable('sessions')) {
            $kicked = DB::table('sessions')->where('user_id', $targetUser->id)->delete();
        }

        ActivityLog::log(
            'user_suspended',
            'security',
            "Suspended account {$targetUser->name} ({$targetUser->email}) and terminated {$kicked} active session(s)",
            null,
            null,
            $targetUser
        );

        return response()->json([
            'success' => true,
            'message' => "Account {$targetUser->name} suspended and {$kicked} active session(s) terminated.",
            'kicked'  => $kicked,
        ]);
    }

    /**
     * Resolve a target user by ID, email, or name for active countermeasure actions.
     */
    protected function resolveCountermeasureUser(?int $userId, ?string $userQuery): ?User
    {
        if ($userId) {
            return User::find($userId);
        }

        $query = trim((string) $userQuery);
        if ($query === '') {
            return null;
        }

        return User::where('email', $query)->orWhere('name', $query)->first();
    }
}
