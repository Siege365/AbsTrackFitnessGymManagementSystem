<!-- Sub-Module 1: System Hardening & Configuration Scanner (Executive Audit Sheet) -->
<div class="card clean-security-card">
    <div class="card-header">
        <h4>
            <i class="mdi mdi-tune-vertical text-warning mr-1"></i> System Hardening & Configuration Scanner
        </h4>
        <small class="text-muted" id="scannerLastRun">
            <i class="mdi mdi-clock-outline"></i> Last Scan: {{ $latestScan ? $latestScan->created_at->format('M d, Y h:i A') : now()->format('M d, Y h:i A') }}
        </small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table security-table">
                <thead>
                    <tr>
                        <th style="width: 25%;">Audit Parameter</th>
                        <th style="width: 18%;">Category</th>
                        <th style="width: 14%;">Status</th>
                        <th style="width: 43%;">Diagnostic Finding & Recommended Action</th>
                    </tr>
                </thead>
                <tbody id="scannerResultsBody">
                    @if(!empty($latestScan->results))
                        @foreach($latestScan->results as $key => $check)
                            <tr>
                                <td>
                                    <div class="security-param-title">{{ $check['title'] ?? $key }}</div>
                                    <div class="security-param-sub">Parameter ID: <code>{{ $key }}</code></div>
                                </td>
                                <td>
                                    <span class="badge badge-clean-info">{{ $check['category'] ?? 'Core' }}</span>
                                </td>
                                <td>
                                    @if(($check['status'] ?? '') === 'pass')
                                        <span class="badge badge-clean-pass">
                                            <i class="mdi mdi-check"></i> PASS
                                        </span>
                                    @elseif(($check['status'] ?? '') === 'warning')
                                        <span class="badge badge-clean-warn">
                                            <i class="mdi mdi-alert"></i> WARNING
                                        </span>
                                    @else
                                        <span class="badge badge-clean-danger">
                                            <i class="mdi mdi-close"></i> CRITICAL
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <div class="security-finding-text">{{ $check['detail'] ?? '' }}</div>
                                    <div class="security-rec-text">
                                        <i class="mdi mdi-lightbulb-on-outline mr-1"></i> {{ $check['recommended'] ?? 'Maintain current configuration.' }}
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    @else
                        <tr>
                            <td colspan="4" class="text-center py-4 text-muted">No scan results found. Click "Run Security Scan" to perform an audit.</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>
</div>
