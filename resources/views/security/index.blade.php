@extends('layouts.admin')

@section('title', 'CyberShield AI - Security Assessment & Vulnerability Subsystem')

@push('styles')
@vite(['resources/css/security-assessment.css'])
@endpush

@section('content')
<div class="cybershield-shell" id="cybershieldShell" data-admin-ip="{{ $currentAdminIp ?? '127.0.0.1' }}">

  <!-- 1. Page Header (Matches Native AbsTrack Header Style) -->
  <div class="card page-header-card security-page-header">
      <div class="card-body page-header-body">
          <div>
              <h2 class="page-header-title">CyberShield Security Center</h2>
              <p class="page-header-subtitle">System Hardening, Real-time Threat Intelligence & Vulnerability Audits.</p>
          </div>
          <div class="security-header-actions">
              <button type="button" class="live-feed-pill active" id="btnLiveFeedToggle" title="Toggle 5-second real-time telemetry refresh">
                  <span class="live-dot"></span>
                  <span id="liveFeedLabel">Live</span>
                  <small id="liveFeedClock" class="live-clock"></small>
              </button>
              <div class="text-scale-control" role="group" aria-label="Text readability size">
                  <button type="button" class="text-scale-btn active" data-scale="normal" title="Standard text size">A</button>
                  <button type="button" class="text-scale-btn" data-scale="large" title="Large text size">A+</button>
                  <button type="button" class="text-scale-btn" data-scale="xlarge" title="Extra large text size">A++</button>
              </div>
              <span class="security-role-pill">
                  <i class="mdi mdi-shield-account"></i> Owner, Manager & Admin Clearance
              </span>
              <a href="{{ route('security.export-report') }}" class="btn btn-outline-warning" target="_blank">
                  <i class="mdi mdi-file-pdf-box"></i> Export Audit PDF
              </a>
              <button class="btn btn-page-action" id="btnRunSystemScan">
                  <i class="mdi mdi-radar"></i> Run Security Scan
              </button>
          </div>
      </div>
  </div>

  <!-- 2. Standard AbsTrack KPI Statistics Cards -->
  @include('security.partials._kpi-cards')

  <!-- 3. Page Segmented Tabs (Matches Native AbsTrack Design) -->
  <div class="security-tabs-container">
      <button class="security-tab-btn active" data-tab="tab-scanner">
          <i class="mdi mdi-tune-vertical"></i>
          <span>Hardening Scanner</span>
          <span class="tab-count-pill" id="tabBadgeChecks">{{ $latestScan ? $latestScan->total_checks : 12 }}</span>
      </button>

      <button class="security-tab-btn" data-tab="tab-threats">
          <i class="mdi mdi-alert-decagram-outline"></i>
          <span>Threat Intelligence</span>
          <span class="tab-count-pill" id="tabBadgeAlerts">{{ $activeAlertsCount }}</span>
      </button>

      <button class="security-tab-btn" data-tab="tab-owasp">
          <i class="mdi mdi-clipboard-check-outline"></i>
          <span>OWASP Matrix</span>
          <span class="tab-count-pill" id="tabBadgeOwasp">{{ $owaspScore }}%</span>
      </button>

      <button class="security-tab-btn" data-tab="tab-advisor">
          <i class="mdi mdi-robot-outline"></i>
          <span>AI Security Advisor</span>
          <span class="tab-count-pill">{{ $isAiLive ? 'Gemini' : 'Local' }}</span>
      </button>
  </div>

  <!-- 4. Sub-Module Content Panes -->
  <div class="tab-content">
      <!-- Tab 1: Hardening & Configuration Scanner -->
      <div class="security-tab-pane active" id="tab-scanner">
          @include('security.partials._tab-scanner')
      </div>

      <!-- Tab 2: AI Threat Intelligence -->
      <div class="security-tab-pane" id="tab-threats">
          @include('security.partials._tab-threats')
      </div>

      <!-- Tab 3: OWASP Vulnerability Matrix -->
      <div class="security-tab-pane" id="tab-owasp">
          @include('security.partials._tab-owasp')
      </div>

      <!-- Tab 4: AI Security Advisor -->
      <div class="security-tab-pane" id="tab-advisor">
          @include('security.partials._tab-advisor')
      </div>
  </div>

</div>
@endsection

@push('scripts')
@vite(['resources/js/pages/security-assessment.js'])
@endpush
