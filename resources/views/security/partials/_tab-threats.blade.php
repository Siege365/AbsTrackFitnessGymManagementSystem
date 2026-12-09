<!-- Sub-Module 2: AI Threat Intelligence, HTTP Sensor & Real-time Logs -->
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
                            <div class="text-muted mb-2" style="font-size: 0.78rem;">
                                <i class="mdi mdi-note-text-outline text-info"></i> Note: {{ $alert->resolution_notes }}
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

    <!-- Right Column: HTTP Intrusion Sensor + Audit Trail -->
    <div class="col-12 col-lg-5">
        <!-- HTTP Traffic Sensor -->
        <div class="card clean-security-card w-100">
            <div class="card-header">
                <h4>
                    <i class="mdi mdi-lan-connect text-danger mr-1"></i> HTTP Traffic Sensor
                </h4>
                <span class="badge {{ config('services.security.traffic_sensor_enabled', true) ? 'badge-clean-pass' : 'badge-clean-warn' }}">
                    {{ config('services.security.traffic_sensor_enabled', true) ? 'Layer-7 Active' : 'Disabled' }}
                </span>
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
                                        <div class="text-muted mt-1" style="font-size: 0.78rem;">
                                            {{ $event->method }} {{ \Illuminate\Support\Str::limit($event->path, 35) }}
                                        </div>
                                    </td>
                                    <td><small class="text-white-50">{{ $event->ip_address }}</small></td>
                                    <td><small class="text-muted">{{ $event->status_code }}</small></td>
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

        <!-- Recent Activity Logs -->
        <div class="card clean-security-card w-100">
            <div class="card-header">
                <h4>
                    <i class="mdi mdi-history text-info mr-1"></i> Security Audit Trail
                </h4>
                <a href="{{ route('activity-logs.index') }}" class="btn btn-sm btn-outline-light">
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
                        <tbody>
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
