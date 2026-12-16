<?php

namespace App\Http\Middleware;

use App\Models\SecurityBlockedIp;
use App\Models\SecurityThreatAlert;
use App\Models\SecurityTrafficEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class HttpTrafficSensorMiddleware
{
    /**
     * Monitor Layer-7 HTTP traffic for probe signatures, scanners, active IP blocks, and 403/429 bursts.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $path = '/' . ltrim($request->path(), '/');

        // Active Defense Countermeasure: enforce CyberShield IP Blocklist (never block /up healthcheck)
        if ($path !== '/up' && SecurityBlockedIp::isIpBlocked($request->ip())) {
            $blockedResponse = $request->expectsJson()
                ? response()->json([
                    'success' => false,
                    'message' => 'Access denied by CyberShield Active Defense. Your IP address is blocked.',
                ], 403)
                : response('403 Forbidden — Access denied by CyberShield Active Defense.', 403);

            if (config('services.security.traffic_sensor_enabled', true)) {
                $this->recordTelemetry($request, $blockedResponse, [
                    'category' => 'blocked_ip_hit',
                    'severity' => 'high',
                    'snippet'  => 'Blocked IP attempted access to ' . substr($path, 0, 120),
                ]);
            }

            return $blockedResponse;
        }

        // Active Defense Countermeasure: force-logout suspended/inactive accounts immediately on any request
        if (Auth::check() && (Auth::user()->status ?? 'active') === 'inactive') {
            Auth::logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Your account has been suspended by an administrator.'], 403)
                : redirect('/login')->withErrors(['email' => 'Your account has been suspended by an administrator.']);
        }

        $detected = null;

        if (config('services.security.traffic_sensor_enabled', true)) {
            $detected = $this->inspectRequest($request);
        }

        $response = $next($request);

        if (config('services.security.traffic_sensor_enabled', true)) {
            $this->recordTelemetry($request, $response, $detected);
        }

        return $response;
    }

    /**
     * Inspect incoming URL path, user-agent, and non-sensitive inputs for attack signatures.
     */
    protected function inspectRequest(Request $request): ?array
    {
        $path = '/' . ltrim($request->path(), '/');
        $fullUri = urldecode($request->getRequestUri());
        $userAgent = (string) $request->userAgent();

        // Check scanner / exploit User-Agents
        if (preg_match('/\b(sqlmap|nikto|nessus|acunetix|wpscan|dirbuster|gobuster|masscan|zgrab)\b/i', $userAgent, $uaMatch)) {
            return [
                'category' => 'scanner_bot',
                'severity' => 'high',
                'snippet'  => 'Scanner UA detected: ' . substr($userAgent, 0, 140),
            ];
        }

        // Check path traversal & sensitive file probing
        if (preg_match('/(\.\.\/|\.\.\\\\|\/\.env|\/\.git|\/etc\/passwd|wp-login\.php|phpmyadmin)/i', $fullUri)) {
            return [
                'category' => 'path_traversal',
                'severity' => 'high',
                'snippet'  => 'URI probe: ' . substr($fullUri, 0, 160),
            ];
        }

        // Skip payload inspection on CyberShield AI Advisor queries so admins can ask security questions safely
        if (str_starts_with($path, '/security/advisor') || str_starts_with($path, '/security/api/advisor')) {
            return null;
        }

        // Build safe inspection string excluding secrets and CSRF token
        $safeInputs = $request->except(['password', 'password_confirmation', 'current_password', '_token']);
        $flatPayload = $fullUri . ' ' . $this->flattenInputs($safeInputs);

        // SQL Injection probe detection
        if (preg_match('/(\bunion\s+(?:all\s+)?select\b|\bor\s+1\s*=\s*1\b|\bsleep\s*\(\s*\d+\s*\)|\bbenchmark\s*\(|;\s*drop\s+table\b|\binformation_schema\b)/i', $flatPayload, $sqliMatch)) {
            return [
                'category' => 'sqli_probe',
                'severity' => 'critical',
                'snippet'  => 'SQLi signature matched: ' . substr($sqliMatch[0], 0, 120),
            ];
        }

        // XSS probe detection
        if (preg_match('/(<script\b|javascript:|on(?:error|load|mouseover)\s*=|<iframe\b)/i', $flatPayload, $xssMatch)) {
            return [
                'category' => 'xss_probe',
                'severity' => 'high',
                'snippet'  => 'XSS signature matched: ' . substr($xssMatch[0], 0, 120),
            ];
        }

        return null;
    }

    /**
     * Persist traffic telemetry and escalate bursts to SecurityThreatAlert.
     */
    protected function recordTelemetry(Request $request, Response $response, ?array $detected): void
    {
        try {
            $statusCode = $response->getStatusCode();

            if (!$detected && in_array($statusCode, [403, 429], true)) {
                $detected = [
                    'category' => $statusCode === 429 ? 'rate_limit_hit' : 'forbidden_probe',
                    'severity' => $statusCode === 429 ? 'medium' : 'low',
                    'snippet'  => "HTTP {$statusCode} on " . substr('/' . ltrim($request->path(), '/'), 0, 140),
                ];
            }

            if (!$detected) {
                return;
            }

            $ip = $request->ip() ?? '127.0.0.1';
            $user = Auth::user();

            SecurityTrafficEvent::create([
                'ip_address'      => $ip,
                'method'          => $request->method(),
                'path'            => substr('/' . ltrim($request->path(), '/'), 0, 490),
                'user_agent'      => substr((string) $request->userAgent(), 0, 490),
                'threat_category' => $detected['category'],
                'severity'        => $detected['severity'],
                'payload_snippet' => $detected['snippet'],
                'status_code'     => $statusCode,
                'user_id'         => $user?->id,
                'user_name'       => $user?->name,
            ]);

            // Escalate critical probes or repeated probes (3+ in 10 minutes) into an active Threat Alert
            $recentCount = SecurityTrafficEvent::where('ip_address', $ip)
                ->where('created_at', '>=', now()->subMinutes(10))
                ->count();

            if ($detected['severity'] === 'critical' || $recentCount >= 3) {
                $title = match ($detected['category']) {
                    'sqli_probe'     => 'SQL Injection Probe Detected',
                    'xss_probe'      => 'Cross-Site Scripting (XSS) Probe Detected',
                    'path_traversal' => 'Sensitive Path / .env Traversal Probe',
                    'scanner_bot'    => 'Automated Vulnerability Scanner Detected',
                    'rate_limit_hit' => 'HTTP Rate-Limit Threshold Exceeded',
                    default          => 'Suspicious HTTP Probe Burst',
                };

                $alreadyActive = SecurityThreatAlert::where('title', $title)
                    ->where('source_ip', $ip)
                    ->where('status', 'active')
                    ->where('created_at', '>=', now()->subMinutes(30))
                    ->exists();

                if (!$alreadyActive) {
                    SecurityThreatAlert::create([
                        'threat_type'   => $detected['category'],
                        'severity'      => $detected['severity'],
                        'title'         => $title,
                        'description'   => "{$detected['snippet']} on route {$request->method()} /" . ltrim($request->path(), '/') . " ({$recentCount} event(s) in last 10m).",
                        'source_ip'     => $ip,
                        'affected_user' => $user?->email ?? 'Unauthenticated Visitor',
                        'metadata'      => ['status_code' => $statusCode, 'category' => $detected['category']],
                        'status'        => 'active',
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // Never allow telemetry failure to interrupt application traffic
        }
    }

    /**
     * Flatten nested input arrays into a bounded string for inspection.
     */
    protected function flattenInputs(array $inputs): string
    {
        $parts = [];
        array_walk_recursive($inputs, function ($value) use (&$parts) {
            if (is_string($value) || is_numeric($value)) {
                $parts[] = substr((string) $value, 0, 500);
            }
        });

        return substr(implode(' ', $parts), 0, 4000);
    }
}

