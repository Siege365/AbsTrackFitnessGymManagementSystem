<!-- Sub-Module 4: AI Security Advisor (Interactive Executive Copilot) -->
<div class="row">
    <!-- Left Column: Interactive Advisor Console -->
    <div class="col-12 col-lg-8 grid-margin stretch-card">
        <div class="card clean-security-card w-100">
            <div class="card-header flex-wrap gap-2">
                <h4>
                    <i class="mdi mdi-robot-outline text-info mr-1"></i> CyberShield AI Security Advisor
                </h4>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <select id="advisorTopicSelect" class="form-control form-control-sm bg-dark text-white border-secondary mr-2" style="width: auto;" title="AI Specialization Role">
                        @foreach($aiPolicy['topics'] ?? [] as $key => $topicMeta)
                            <option value="{{ $key }}">{{ $topicMeta['label'] }}</option>
                        @endforeach
                    </select>
                    <span class="badge {{ $isAiLive ? 'badge-clean-pass' : 'badge-clean-info' }} mr-2" id="advisorEngineBadge">
                        <i class="mdi {{ $isAiLive ? 'mdi-check-decagram' : 'mdi-shield-outline' }}"></i>
                        {{ $isAiLive ? 'Gemini AI Live' : 'Offline Heuristic Engine' }}
                    </span>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnClearAdvisorHistory" title="Clear personal chat history">
                        <i class="mdi mdi-delete-sweep-outline"></i> Clear
                    </button>
                </div>
            </div>
            <div class="card-body">
                <!-- Quick Prompt Chips (auto-switch specialization topic) -->
                <div class="advisor-prompt-bar">
                    <button type="button" class="advisor-prompt-btn advisor-prompt-chip" data-topic="financial" data-prompt="How secure are our cashier refund and financial permissions?">
                        <i class="mdi mdi-cash-refund"></i> Audit cashier refund security
                    </button>
                    <button type="button" class="advisor-prompt-btn advisor-prompt-chip" data-topic="hardening" data-prompt="Generate Content Security Policy (CSP) headers for our web server.">
                        <i class="mdi mdi-code-tags"></i> Generate CSP defensive headers
                    </button>
                    <button type="button" class="advisor-prompt-btn advisor-prompt-chip" data-topic="incident_response" data-prompt="What brute-force and HTTP probe safeguards are currently active?">
                        <i class="mdi mdi-shield-lock"></i> Check brute-force & probe safeguards
                    </button>
                    <button type="button" class="advisor-prompt-btn advisor-prompt-chip" data-topic="hardening" data-prompt="What should our checklist be before deploying this gym platform to public hosting?">
                        <i class="mdi mdi-rocket-launch"></i> Production deployment checklist
                    </button>
                </div>

                <!-- Chat History Console Stream -->
                <div class="advisor-chat-stream" id="advisorChatHistory">
                    <!-- Default Welcome AI Message -->
                    <div class="msg-ai" id="advisorWelcomeBubble">
                        <div class="d-flex align-items-center mb-2">
                            <span class="badge badge-clean-info mr-2"><i class="mdi mdi-robot"></i> CyberShield AI</span>
                            <small class="text-muted">Defensive Security Copilot</small>
                        </div>
                        <div>
                            Hello <strong>{{ Auth::user()->name }}</strong>. I am <strong>{{ $aiPolicy['identity']['name'] ?? 'CyberShield AI' }}</strong>, governed by defensive-only guardrails, secret/PII redaction, and injection isolation.<br><br>
                            Select a specialization role above or click a quick topic to analyze system posture, POS fraud controls, or production deployment readiness.
                        </div>
                    </div>

                    <!-- Persisted Consultation History (Scoped per User) -->
                    @foreach($recentConsultations as $item)
                        <div class="msg-user">{{ $item->query }}</div>
                        <div class="msg-ai" data-raw-markdown="{{ e($item->ai_response) }}">
                            <div class="d-flex align-items-center mb-2">
                                <span class="badge badge-clean-info mr-2"><i class="mdi mdi-robot"></i> CyberShield AI</span>
                                <small class="text-muted">{{ $aiPolicy['topics'][$item->topic]['label'] ?? ucfirst($item->topic) }} &bull; {{ $item->created_at->format('M d, h:i A') }}</small>
                            </div>
                            <div class="advisor-markdown-target">{!! nl2br(e($item->ai_response)) !!}</div>
                            @if(!empty($item->suggested_actions))
                                <div class="mt-3 pt-2 border-top border-secondary">
                                    <small class="text-warning font-weight-bold"><i class="mdi mdi-checkbox-marked-circle-outline"></i> Recommended Next Actions:</small>
                                    <ul class="pl-3 mt-1 mb-0" style="font-size: 0.85rem; color: #b0b0b0;">
                                        @foreach($item->suggested_actions as $action)
                                            <li>{{ $action }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <!-- Input Form -->
                <form id="advisorForm">
                    <div class="advisor-input-box">
                        <input type="text"
                               id="advisorQueryInput"
                               class="form-control"
                               placeholder="Ask the AI Security Advisor anything about vulnerabilities, RBAC, or production deployment..."
                               required
                               autocomplete="off">
                        <button type="submit">
                            <i class="mdi mdi-send"></i> Consult AI
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: AI Governance Policy & Live Security Profile -->
    <div class="col-12 col-lg-4 grid-margin stretch-card">
        <div class="card clean-security-card w-100">
            <div class="card-header">
                <h4>
                    <i class="mdi mdi-shield-account-outline text-warning mr-1"></i> AI Governance & Profile
                </h4>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <small class="text-uppercase text-muted font-weight-bold d-block mb-2">AI Role & Guardrails</small>
                    <div class="info-row-item">
                        <span class="info-row-label">Policy Mode</span>
                        <span class="info-row-val text-success">Defensive-Only</span>
                    </div>
                    <div class="info-row-item">
                        <span class="info-row-label">Secret & Key Redaction</span>
                        <span class="info-row-val text-success">Active (Pre-Outbound)</span>
                    </div>
                    <div class="info-row-item">
                        <span class="info-row-label">Log Injection Shield</span>
                        <span class="info-row-val text-info">Isolated XML Boundary</span>
                    </div>
                    <div class="info-row-item">
                        <span class="info-row-label">Model & Temp</span>
                        <span class="info-row-val">{{ $aiPolicy['gemini']['model'] ?? 'gemini-1.5-flash' }} ({{ $aiPolicy['gemini']['advisor_temperature'] ?? 0.3 }})</span>
                    </div>
                    <div class="info-row-item">
                        <span class="info-row-label">Safety Threshold</span>
                        <span class="info-row-val">Medium+ Blocked</span>
                    </div>
                </div>

                <div class="pt-2 border-top border-dark">
                    <small class="text-uppercase text-muted font-weight-bold d-block mb-2">Runtime Environment</small>
                    <div class="info-row-item">
                        <span class="info-row-label">Environment</span>
                        <span class="info-row-val {{ app()->environment('production') ? 'text-success' : 'text-warning' }}">
                            {{ strtoupper(app()->environment()) }} (Debug: {{ config('app.debug') ? 'ON' : 'OFF' }})
                        </span>
                    </div>
                    <div class="info-row-item">
                        <span class="info-row-label">Security Headers</span>
                        <span class="info-row-val {{ config('services.security.headers_enabled', true) ? 'text-success' : 'text-warning' }}">
                            {{ config('services.security.headers_enabled', true) ? 'Enforced' : 'Disabled' }}
                        </span>
                    </div>
                    <div class="info-row-item">
                        <span class="info-row-label">Session Encryption</span>
                        <span class="info-row-val {{ config('session.encrypt') ? 'text-success' : 'text-warning' }}">
                            {{ config('session.encrypt') ? 'Encrypted' : 'Plaintext (Dev)' }}
                        </span>
                    </div>
                    <div class="info-row-item">
                        <span class="info-row-label">External APIs</span>
                        <span class="info-row-val">
                            OSV: {{ config('services.security.osv_enabled', true) ? 'ON' : 'OFF' }} | AbuseIPDB: {{ !empty(config('services.abuseipdb.api_key')) ? 'ON' : 'Optional' }}
                        </span>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-top border-dark">
                    <a href="{{ route('security.export-report') }}" target="_blank" class="btn btn-outline-warning btn-block">
                        <i class="mdi mdi-file-pdf-box mr-1"></i> Export Full Audit PDF
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
