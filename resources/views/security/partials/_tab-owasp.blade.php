<!-- Sub-Module 3: OWASP Top 10 Vulnerability Matrix (Standardized Assessment Table) -->
<div class="card clean-security-card">
    <div class="card-header">
        <h4>
            <i class="mdi mdi-clipboard-check-outline text-success mr-1"></i> OWASP Top 10 Vulnerability Matrix
        </h4>
        <span class="badge badge-clean-pass" id="owaspOverallBadge">
            <i class="mdi mdi-check-all"></i> Overall Compliance: {{ $owaspScore }}%
        </span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table security-table">
                <thead>
                    <tr>
                        <th style="width: 10%;">Standard</th>
                        <th style="width: 26%;">Vulnerability Category</th>
                        <th style="width: 16%;">Compliance</th>
                        <th style="width: 48%;">Defensive Implementation in AbsTrack</th>
                    </tr>
                </thead>
                <tbody id="owaspMatrixBody">
                    @foreach($owaspMatrix as $item)
                        <tr>
                            <td>
                                <span class="badge badge-clean-info font-weight-bold">{{ $item['id'] }}</span>
                            </td>
                            <td>
                                <div class="security-param-title">{{ $item['title'] }}</div>
                                <div class="security-param-sub">{{ $item['description'] }}</div>
                            </td>
                            <td>
                                @if($item['status'] === 'pass')
                                    <span class="badge badge-clean-pass">
                                        <i class="mdi mdi-check"></i> {{ $item['compliance'] }}
                                    </span>
                                @else
                                    <span class="badge badge-clean-warn">
                                        <i class="mdi mdi-alert"></i> {{ $item['compliance'] }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                <div class="security-finding-text mb-0">
                                    {{ $item['details'] }}
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
