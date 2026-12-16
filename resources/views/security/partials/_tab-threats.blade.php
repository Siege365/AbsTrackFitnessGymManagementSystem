<!-- Sub-Module 2: AI Threat Intelligence, HTTP Sensor, Active Countermeasures & Real-time Logs -->
@php
    $blockedIpList = ($blockedIps ?? collect())->pluck('ip_address')->all();
    $adminIp = $currentAdminIp ?? '127.0.0.1';
@endphp

<div class="row">
    <!-- Left Column: Threat Intelligence & Anomaly Alerts -->
    <div class="col-12 col-lg-7 grid-margin stretch-card">
        <div class="card clean-security-card w-100">
            <div class="card-header">
                <h4>
                    <i class="mdi mdi-alert-decagram-outline text-warning mr-1"></i> Threat & Anomaly Feed
                </h4>
                <button class="btn btn-sm btn-outline-warning" id="btnAnalyzeThreats">
                    <i class="mdi mdi-radar mr-1"></i> Analyze Logs & Traffic
                </button>
            </div>
            <div class="card-body" id="threatAlertsContainer">
                @forelse($threatAlerts as $alert)
                    @php
                        $sourceIp = $alert->source_ip ?? '';
                        $isValidIp = filter_var($sourceIp, FILTER_VALIDATE_IP) !== false;
                        $isBlocked = $isValidIp && in_array($sourceIp, $blockedIpList, true);
                        $canBlockIp = $isValidIp && $sourceIp !== $adminIp;
                        $hasAccountAction = in_array($alert->threat_type, ['concurrent_session', 'insider_fraud', 'suspicious_refund', 'off_hours'], true)
                            && (!empty($alert->metadata['user_id']) || !empty($alert->affected_user));
                    @endphp
                    <div class="clean-threat-item" id="threatCard_{{ $alert->id }}">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div class="clean-threat-title">{{ $alert->title }}</div>
                            <div class="d-flex align-items-center gap-2">
                                @if(!empty($alert->metadata['abuseipdb']))
                                    <span class="badge badge-clean-warn mr-1" title="AbuseIPDB Confidence">
                                        Abuse Score: {{ $alert->metadata['abuseipdb']['confidence_score'] ?? 0 }}%
                                    </span>
                                @endif
                                @if($alert->severity === 'critical' || $alert->severity === 'high')
                                    <span class="badge badge-clean-danger">{{ strtoupper($alert->severity) }}</span>
                                @elseif($alert->severity === 'medium')
                                    <span class="badge badge-clean-warn">{{ strtoupper($alert->severity) }}</span>
                                @else
                                    <span class="badge badge-clean-info">{{ strtoupper($alert->severity) }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="clean-threat-desc">{{ $alert->description }}</div>
                        @if($alert->resolution_notes)
                            <div class="clean-threat-note">
                                <i class="mdi mdi-note-text-outline mr-1"></i> Note: {{ $alert->resolution_notes }}
                            </div>
                        @endif
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top border-dark flex-wrap gap-2">
                            <div class="clean-threat-meta">
                                <span><i class="mdi mdi-ip-network-outline"></i> {{ $alert->source_ip ?? '127.0.0.1' }}</span>
                                @if($alert->affected_user)
                                    <span><i class="mdi mdi-account-outline"></i> {{ $alert->affected_user }}</span>
                                @endif
                                <span><i class="mdi mdi-clock-outline"></i> {{ $alert->created_at->diffForHumans() }}</span>
                            </div>
                            <div class="threat-action-slot d-flex align-items-center gap-1 flex-wrap">
                                @if($canBlockIp && !$isBlocked)
                                    <button class="btn btn-sm btn-outline-danger btn-block-ip mr-1"
                                            data-ip="{{ $sourceIp }}"
                                            data-reason="{{ $alert->title }}"
                                            title="Block this IP immediately (HTTP 403)">
                                        <i class="mdi mdi-cancel"></i> Block IP
                                    </button>
                                @elseif($isBlocked)
                                    <span class="badge badge-clean-danger mr-1"><i class="mdi mdi-shield-lock"></i> IP Blocked</span>
                                @endif

                                @if($hasAccountAction)
                                    <button class="btn btn-sm btn-outline-warning btn-kick-sessions mr-1"
                                            data-user-id="{{ $alert->metadata['user_id'] ?? '' }}"
                                            data-user-query="{{ $alert->affected_user ?? '' }}"
                                            title="Force logout all active sessions for this user">
                                        <i class="mdi mdi-account-off-outline"></i> Kick Sessions
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger btn-suspend-user mr-1"
                                            data-user-id="{{ $alert->metadata['user_id'] ?? '' }}"
                                            data-user-query="{{ $alert->affected_user ?? '' }}"
                                            title="Suspend account and terminate sessions">
                                        <i class="mdi mdi-account-lock-outline"></i> Suspend
                                    </button>
                                @endif

                                @if($alert->status === 'resolved' || $alert->status === 'dismissed')
                                    <span class="badge badge-clean-pass"><i class="mdi mdi-check"></i> {{ ucfirst($alert->status) }}</span>
                                @else
                                    @if($alert->status === 'investigating')
                                        <span class="badge badge-clean-warn mr-1"><i class="mdi mdi-magnify"></i> Investigating</span>
                                    @else
                                        <button class="btn btn-sm btn-outline-warning btn-triage-alert mr-1" data-id="{{ $alert->id }}" data-status="investigating">
                                            <i class="mdi mdi-magnify"></i> Investigate
                                        </button>
                                    @endif
                                    <button class="btn btn-sm btn-outline-success btn-triage-alert mr-1" data-id="{{ $alert->id }}" data-status="resolved">
                                        <i class="mdi mdi-check"></i> Resolve
                                    </button>
                                    <button class="btn btn-sm btn-outline-secondary btn-triage-alert" data-id="{{ $alert->id }}" data-status="dismissed">
                                        <i class="mdi mdi-close"></i> Dismiss
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-center py-5 text-muted">
                        <i class="mdi mdi-shield-check text-success" style="font-size: 3rem;"></i>
                        <p class="mt-2 mb-0">No threat anomalies detected. All auth, POS refund, and HTTP traffic metrics are clean.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Right Column: HTTP Intrusion Sensor + Active IP Blocklist + Audit Trail -->
    <div class="col-12 col-lg-5">
        <!-- HTTP Traffic Sensor -->
        <div class="card clean-security-card w-100">
            <div class="card-header">
                <h4>
                    <i class="mdi mdi-lan-connect text-danger mr-1"></i> HTTP Traffic Sensor
                </h4>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge {{ config('services.security.traffic_sensor_enabled', true) ? 'badge-clean-pass' : 'badge-clean-warn' }}">
                        {{ config('services.security.traffic_sensor_enabled', true) ? 'Layer-7 Active' : 'Disabled' }}
                    </span>
                    <button type="button" class="btn btn-sm btn-cs-ghost" id="btnOpenTrafficModal">
                        View All
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table security-table">
                        <thead>
                            <tr>
                                <th>Probe / Route</th>
                                <th>IP</th>
                                <th>HTTP</th>
                            </tr>
                        </thead>
                        <tbody id="trafficEventsBody">
                            @forelse($trafficEvents as $event)
                                <tr>
                                    <td>
                                        <span class="badge {{ $event->severity === 'critical' || $event->severity === 'high' ? 'badge-clean-danger' : 'badge-clean-warn' }}">
                                            {{ strtoupper($event->threat_category) }}
                                        </span>
                                        <div class="security-param-sub mt-1">
                                            {{ $event->method }} {{ \Illuminate\Support\Str::limit($event->path, 35) }}
                                        </div>
                                    </td>
                                    <td><span class="security-param-sub">{{ $event->ip_address }}</span></td>
                                    <td><span class="security-param-sub">{{ $event->status_code }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center py-4 text-muted">No suspicious HTTP probes captured in last 24h.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Active IP Blocklist (Active Defense Countermeasure) -->
        <div class="card clean-security-card w-100" id="blockedIpsCard">
            <div class="card-header">
                <h4>
                    <i class="mdi mdi-shield-lock-outline text-danger mr-1"></i> Active IP Blocklist
                </h4>
                <span class="badge badge-clean-danger" id="blockedIpsCountBadge">{{ ($blockedIps ?? collect())->count() }} Blocked</span>
            </div>
            <div class="card-body">
                <form id="manualBlockIpForm" class="d-flex gap-2 mb-3">
                    <input type="text" id="manualBlockIpInput" class="form-control form-control-sm cs-dark-input" placeholder="Enter attacker IP (e.g. 203.0.113.50)" required>
                    <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap">
                        <i class="mdi mdi-cancel"></i> Block IP
                    </button>
                </form>
                <div id="blockedIpsList">
                    @forelse(($blockedIps ?? collect()) as $blocked)
                        <div class="blocked-ip-row">
                            <div>
                                <div class="font-weight-bold text-white">{{ $blocked->ip_address }}</div>
                                <div class="security-param-sub">{{ \Illuminate\Support\Str::limit($blocked->reason ?? 'Manual block', 42) }}</div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-success btn-unblock-ip" data-id="{{ $blocked->id }}">
                                <i class="mdi mdi-lock-open-outline"></i> Unblock
                            </button>
                        </div>
                    @empty
                        <div class="text-center py-2 text-muted small">No IPs currently blocked. Click "Block IP" on any threat or enter one above.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Recent Activity Logs -->
        <div class="card clean-security-card w-100">
            <div class="card-header">
                <h4>
                    <i class="mdi mdi-history text-info mr-1"></i> Security Audit Trail
                </h4>
                <a href="{{ route('activity-logs.index') }}" class="btn btn-sm btn-cs-ghost">
                    View All
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table security-table">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Action</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody id="auditTrailBody">
                            @forelse($recentSecurityLogs as $log)
                                <tr>
                                    <td>
                                        <div class="font-weight-bold text-white">{{ $log->user_name ?? 'System' }}</div>
                                        <small class="text-muted">{{ $log->ip_address ?? '127.0.0.1' }}</small>
                                    </td>
                                    <td>
                                        <span class="badge {{ $log->action === 'failed_login' ? 'badge-clean-danger' : 'badge-clean-info' }}">
                                            {{ ucfirst(str_replace('_', ' ', $log->action ?? 'Event')) }}
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-muted">{{ $log->created_at ? $log->created_at->format('h:i A') : '--:--' }}</small>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center py-4 text-muted">No recent activity logs recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Full HTTP Traffic Sensor Log Viewer Modal -->
<div class="cs-modal-backdrop" id="trafficLogsModal" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="trafficModalTitle">
    <div class="cs-modal-dialog">
        <div class="cs-modal-header">
            <h4 id="trafficModalTitle" class="mb-0 text-white">
                <i class="mdi mdi-lan-connect text-danger mr-1"></i> Full HTTP Traffic Sensor Logs
            </h4>
            <button type="button" class="btn btn-sm btn-cs-ghost" id="btnCloseTrafficModal">
                <i class="mdi mdi-close"></i> Close
            </button>
        </div>
        <div class="cs-modal-filters">
            <input type="text" id="trafficFilterSearch" value="" autocomplete="off" class="form-control form-control-sm cs-dark-input" placeholder="Search IP, route, payload, or user-agent...">
            <select id="trafficFilterCategory" class="form-control form-control-sm cs-dark-input">
                <option value="">All Categories</option>
                <option value="sqli_probe">SQL Injection Probe</option>
                <option value="xss_probe">XSS Probe</option>
                <option value="path_traversal">Path Traversal</option>
                <option value="scanner_bot">Scanner Bot</option>
                <option value="rate_limit_hit">Rate Limit Hit (429)</option>
                <option value="forbidden_probe">Forbidden Probe (403)</option>
                <option value="blocked_ip_hit">Blocked IP Hit</option>
            </select>
            <select id="trafficFilterSeverity" class="form-control form-control-sm cs-dark-input">
                <option value="">All Severities</option>
                <option value="critical">Critical</option>
                <option value="high">High</option>
                <option value="medium">Medium</option>
                <option value="low">Low</option>
            </select>
            <button type="button" class="btn btn-sm btn-outline-warning" id="btnRefreshTrafficModal">
                <i class="mdi mdi-refresh"></i> Filter
            </button>
        </div>
        <div class="cs-modal-body">
            <div class="table-responsive">
                <table class="table security-table">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Category / Severity</th>
                            <th>Method & Route</th>
                            <th>Payload / Signature</th>
                            <th>Source IP</th>
                            <th>HTTP</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="trafficModalTableBody">
                        <tr><td colspan="7" class="text-center py-4 text-muted">Loading HTTP traffic logs...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="cs-modal-footer">
            <span class="text-muted small" id="trafficModalSummary">Showing 0 events</span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-cs-ghost" id="btnTrafficPrevPage" disabled>Previous</button>
                <button type="button" class="btn btn-sm btn-cs-ghost" id="btnTrafficNextPage" disabled>Next</button>
            </div>
        </div>
    </div>
</div>
