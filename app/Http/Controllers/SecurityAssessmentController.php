<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SecurityAiConsultation;
use App\Models\SecurityScan;
use App\Models\SecurityThreatAlert;
use App\Models\SecurityTrafficEvent;
use App\Services\SecurityAiService;
use App\Services\SecurityScannerService;
use App\Services\ThreatIntelligenceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
            'recentConsultations',
            'owaspMatrix',
            'isAiLive',
            'aiPolicy'
        ));
    }

    /**
     * REST API: Return aggregated overview telemetry for all 4 sub-modules.
     */
    public function overview()
    {
        $latestScan = SecurityScan::latest()->first() ?? $this->scannerService->runSystemScan();
        $owaspData = $this->scannerService->getDynamicOwaspMatrix($latestScan);
        $activeAlertsCount = SecurityThreatAlert::where('status', 'active')->count();

        return response()->json([
            'success' => true,
            'kpis'    => [
                'health_score'     => $latestScan->health_score,
                'passed_checks'    => $latestScan->passed_checks,
                'total_checks'     => $latestScan->total_checks,
                'active_alerts'    => $activeAlertsCount,
                'owasp_score'      => $owaspData['score'],
                'ai_engine'        => $this->aiService->isLiveAiConfigured() ? 'gemini' : 'heuristic',
            ],
            'scan'    => $latestScan,
            'alerts'  => SecurityThreatAlert::latest()->take(12)->get(),
            'traffic' => SecurityTrafficEvent::latest()->take(12)->get(),
            'owasp'   => $owaspData,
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
}
