/**
 * CyberShield AI Security Assessment Subsystem JavaScript
 * AbsTrack Fitness Gym Management System
 */

document.addEventListener('DOMContentLoaded', function () {
    initTabNavigation();
    initScanButton();
    initThreatAnalysis();
    initAdvisorConsole();
    initAlertActions();
    initCountermeasureActions();
    initTrafficModal();
    initLiveFeedPolling();
    formatExistingMarkdownMessages();
});

const TAB_STORAGE_KEY = 'cybershield_active_tab';
const SCALE_STORAGE_KEY = 'cybershield_font_scale';
const LIVE_STORAGE_KEY = 'cybershield_live_feed';

let currentAdminIp = document.getElementById('cybershieldShell')?.getAttribute('data-admin-ip') || '127.0.0.1';
let activeBlockedIpSet = new Set();
let isLivePollingPausedByAction = false;

/**
 * 0. Ethical Readability Text Scale Toggle (A / A+ / A++)
 */
function initFontScaleControls() {
    const shell = document.getElementById('cybershieldShell');
    const buttons = document.querySelectorAll('.text-scale-btn');
    if (!shell || !buttons.length) return;

    const applyScale = (scale) => {
        const valid = ['normal', 'large', 'xlarge'].includes(scale) ? scale : 'normal';
        shell.setAttribute('data-font-scale', valid);
        buttons.forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-scale') === valid);
        });
    };

    applyScale(localStorage.getItem(SCALE_STORAGE_KEY) || 'normal');

    buttons.forEach(btn => {
        btn.addEventListener('click', function () {
            const scale = this.getAttribute('data-scale') || 'normal';
            applyScale(scale);
            localStorage.setItem(SCALE_STORAGE_KEY, scale);
        });
    });
}

/**
 * 1. Sub-Module Tab Switching Navigation (persists active tab)
 */
function initTabNavigation() {
    const tabButtons = document.querySelectorAll('.security-tab-btn');
    const tabPanes = document.querySelectorAll('.security-tab-pane');

    const activateTab = (target) => {
        const btn = document.querySelector(`.security-tab-btn[data-tab="${target}"]`);
        const pane = document.getElementById(target);
        if (!btn || !pane) return;

        tabButtons.forEach(b => b.classList.remove('active'));
        tabPanes.forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        pane.classList.add('active');
    };

    const savedTab = localStorage.getItem(TAB_STORAGE_KEY);
    if (savedTab) {
        activateTab(savedTab);
    }

    tabButtons.forEach(btn => {
        btn.addEventListener('click', function () {
            const target = this.getAttribute('data-tab');
            activateTab(target);
            localStorage.setItem(TAB_STORAGE_KEY, target);
        });
    });
}

/**
 * 2. On-Demand Hardening, Header & OSV.dev CVE Scan (Updates DOM in place)
 */
function initScanButton() {
    const scanBtn = document.getElementById('btnRunSystemScan');
    if (!scanBtn) return;

    scanBtn.addEventListener('click', function () {
        const originalHtml = scanBtn.innerHTML;
        scanBtn.disabled = true;
        scanBtn.innerHTML = '<i class="mdi mdi-loading mdi-spin mr-1"></i> Running Audit...';

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        fetch('/security/api/scanner/run', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            }
        })
        .then(res => res.json())
        .then(data => {
            scanBtn.disabled = false;
            scanBtn.innerHTML = originalHtml;

            if (data.success && data.scan) {
                updateKpis({
                    healthScore: data.scan.health_score,
                    passedChecks: data.scan.passed_checks,
                    totalChecks: data.scan.total_checks,
                    owaspScore: data.owasp_score
                });

                renderScannerTable(data.scan);

                if (data.owasp && data.owasp.items) {
                    renderOwaspMatrix(data.owasp.score, data.owasp.items);
                }

                notifySuccess(`Security scan completed. Health Score: ${data.scan.health_score}%`);
            }
        })
        .catch(err => {
            console.error('Scan error:', err);
            scanBtn.disabled = false;
            scanBtn.innerHTML = originalHtml;
            notifyError('Unable to complete security scan.');
        });
    });
}

/**
 * 3. Threat Intelligence & Log/Refund/Traffic Analysis (Updates DOM in place)
 */
function initThreatAnalysis() {
    const analyzeBtn = document.getElementById('btnAnalyzeThreats');
    if (!analyzeBtn) return;

    analyzeBtn.addEventListener('click', function () {
        const originalHtml = analyzeBtn.innerHTML;
        analyzeBtn.disabled = true;
        analyzeBtn.innerHTML = '<i class="mdi mdi-loading mdi-spin mr-1"></i> Analyzing...';

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        fetch('/security/api/threats/analyze', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            }
        })
        .then(res => res.json())
        .then(data => {
            analyzeBtn.disabled = false;
            analyzeBtn.innerHTML = originalHtml;

            if (data.success) {
                updateKpis({
                    activeAlerts: data.active_count,
                    owaspScore: data.owasp_score
                });

                if (Array.isArray(data.alerts)) {
                    renderThreatAlerts(data.alerts);
                }

                if (Array.isArray(data.traffic)) {
                    renderTrafficEvents(data.traffic);
                }

                notifySuccess(data.message || 'Threat telemetry analysis completed.');
            }
        })
        .catch(err => {
            console.error('Threat analysis error:', err);
            analyzeBtn.disabled = false;
            analyzeBtn.innerHTML = originalHtml;
            notifyError('Threat analysis could not be completed.');
        });
    });
}

/**
 * 4. Alert Triage Actions (Investigate / Resolve / Dismiss + notes)
 */
function initAlertActions() {
    const container = document.getElementById('threatAlertsContainer');
    if (!container) return;

    container.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-triage-alert');
        if (!btn) return;

        const alertId = btn.getAttribute('data-id');
        const targetStatus = btn.getAttribute('data-status') || 'resolved';

        let defaultNote = 'Verified and resolved by security administrator.';
        if (targetStatus === 'investigating') {
            defaultNote = 'Under active investigation by management.';
        } else if (targetStatus === 'dismissed') {
            defaultNote = 'Dismissed as expected / benign activity.';
        }

        const noteInput = window.prompt(`Add triage note for "${targetStatus}" (optional):`, defaultNote);
        if (noteInput === null) return;

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        btn.disabled = true;

        fetch(`/security/api/alerts/${alertId}/resolve`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                status: targetStatus,
                resolution_notes: noteInput.trim() || defaultNote
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success && data.alert) {
                const slot = btn.closest('.threat-action-slot');
                if (slot) {
                    slot.innerHTML = buildTriageSlotHtml(data.alert);
                }

                updateKpis({
                    activeAlerts: data.active_count,
                    owaspScore: data.owasp_score
                });

                notifySuccess(`Threat alert marked as ${targetStatus}.`);
            } else {
                btn.disabled = false;
            }
        })
        .catch(err => {
            btn.disabled = false;
            console.error(err);
            notifyError('Failed to update alert status.');
        });
    });
}

/**
 * 5. AI Security Advisor Console & Persistent Chat History
 */
function initAdvisorConsole() {
    const advisorForm = document.getElementById('advisorForm');
    const advisorInput = document.getElementById('advisorQueryInput');
    const topicSelect = document.getElementById('advisorTopicSelect');
    const chatContainer = document.getElementById('advisorChatHistory');
    const clearBtn = document.getElementById('btnClearAdvisorHistory');
    const promptChips = document.querySelectorAll('.advisor-prompt-chip');

    promptChips.forEach(chip => {
        chip.addEventListener('click', function () {
            const promptText = this.getAttribute('data-prompt');
            const chipTopic = this.getAttribute('data-topic');
            if (topicSelect && chipTopic) {
                topicSelect.value = chipTopic;
            }
            if (advisorInput && promptText) {
                advisorInput.value = promptText;
                advisorInput.focus();
            }
        });
    });

    if (clearBtn && chatContainer) {
        clearBtn.addEventListener('click', function () {
            if (!window.confirm('Clear all saved AI Security Advisor consultation history?')) return;

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            fetch('/security/api/advisor/history', {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const welcome = document.getElementById('advisorWelcomeBubble')?.outerHTML || '';
                    chatContainer.innerHTML = welcome;
                    notifySuccess('Advisor history cleared.');
                }
            })
            .catch(() => notifyError('Unable to clear history.'));
        });
    }

    if (!advisorForm || !advisorInput || !chatContainer) return;

    const submitBtn = advisorForm.querySelector('button[type="submit"]');
    const originalBtnHtml = submitBtn ? submitBtn.innerHTML : '<i class="mdi mdi-send"></i> Consult AI';
    let isAdvisorBusy = false;

    function setAdvisorBusy(busy) {
        isAdvisorBusy = busy;
        if (submitBtn) {
            submitBtn.disabled = busy;
            submitBtn.innerHTML = busy
                ? '<i class="mdi mdi-loading mdi-spin"></i> Thinking...'
                : originalBtnHtml;
        }
        promptChips.forEach(chip => {
            chip.disabled = busy;
        });
        if (!busy && advisorInput) {
            advisorInput.focus();
        }
    }

    // Block Enter key submission while AI is thinking (user can still draft next prompt)
    advisorInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && isAdvisorBusy) {
            e.preventDefault();
        }
    });

    advisorForm.addEventListener('submit', function (e) {
        e.preventDefault();
        if (isAdvisorBusy) return;

        const query = advisorInput.value.trim();
        if (!query) return;

        setAdvisorBusy(true);
        appendChatBubble('user', query);
        advisorInput.value = '';

        const typingId = 'typing_' + Date.now();
        appendTypingIndicator(typingId);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        const selectedTopic = topicSelect ? topicSelect.value : 'general';

        fetch('/security/api/advisor/query', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ query: query, topic: selectedTopic })
        })
        .then(res => res.json())
        .then(data => {
            removeElement(typingId);
            if (data.success && data.consultation) {
                appendChatBubble(
                    'ai',
                    data.consultation.ai_response,
                    data.consultation.suggested_actions || []
                );
            } else {
                appendChatBubble('ai', 'Could not generate a response right now. Please try again.');
            }
        })
        .catch(err => {
            removeElement(typingId);
            appendChatBubble('ai', 'Error connecting to the AI Security Advisor service.');
            console.error(err);
        })
        .finally(() => {
            setAdvisorBusy(false);
        });
    });

    function appendChatBubble(sender, text, actions = []) {
        const bubble = document.createElement('div');
        bubble.className = sender === 'user' ? 'msg-user' : 'msg-ai';

        if (sender === 'user') {
            bubble.innerText = text;
        } else {
            let actionsHtml = '';
            if (actions && actions.length > 0) {
                actionsHtml = `
                    <div class="mt-3 pt-2 border-top border-secondary">
                        <small class="text-warning font-weight-bold"><i class="mdi mdi-checkbox-marked-circle-outline"></i> Recommended Next Actions:</small>
                        <ul class="pl-3 mt-1 mb-0" style="font-size: 0.85rem; color: #b0b0b0;">
                            ${actions.map(a => `<li>${escapeHtml(a)}</li>`).join('')}
                        </ul>
                    </div>
                `;
            }

            bubble.innerHTML = `
                <div class="d-flex align-items-center mb-2">
                    <span class="badge badge-clean-info mr-2"><i class="mdi mdi-robot"></i> CyberShield AI</span>
                    <small class="text-muted">${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</small>
                </div>
                <div>${renderMarkdown(text)}</div>
                ${actionsHtml}
            `;
        }

        chatContainer.appendChild(bubble);
        chatContainer.scrollTop = chatContainer.scrollHeight;
    }

    function appendTypingIndicator(id) {
        const indicator = document.createElement('div');
        indicator.id = id;
        indicator.className = 'msg-ai text-muted';
        indicator.innerHTML = '<i class="mdi mdi-loading mdi-spin mr-1"></i> CyberShield AI is thinking...';
        chatContainer.appendChild(indicator);
        chatContainer.scrollTop = chatContainer.scrollHeight;
    }

    function removeElement(id) {
        const el = document.getElementById(id);
        if (el) el.remove();
    }
}

/* ─── DOM Render Helpers ─── */

function updateKpis({ healthScore, passedChecks, totalChecks, activeAlerts, owaspScore }) {
    if (healthScore !== undefined) {
        const el = document.getElementById('kpiHealthScore');
        if (el) el.innerText = `${healthScore}%`;
    }
    if (passedChecks !== undefined && totalChecks !== undefined) {
        const el = document.getElementById('kpiAuditsRatio');
        if (el) el.innerText = `${passedChecks} / ${totalChecks}`;
        const badge = document.getElementById('tabBadgeChecks');
        if (badge) badge.innerText = totalChecks;
    }
    if (activeAlerts !== undefined) {
        const el = document.getElementById('kpiActiveAlerts');
        if (el) el.innerText = activeAlerts;
        const badge = document.getElementById('tabBadgeAlerts');
        if (badge) badge.innerText = activeAlerts;
    }
    if (owaspScore !== undefined) {
        const el = document.getElementById('kpiOwaspScore');
        if (el) el.innerText = `${owaspScore}%`;
        const badge = document.getElementById('tabBadgeOwasp');
        if (badge) badge.innerText = `${owaspScore}%`;
    }
}

function renderScannerTable(scan) {
    const tbody = document.getElementById('scannerResultsBody');
    const lastRun = document.getElementById('scannerLastRun');
    if (lastRun) {
        lastRun.innerHTML = `<i class="mdi mdi-clock-outline"></i> Last Scan: Just now`;
    }
    if (!tbody || !scan.results) return;

    tbody.innerHTML = Object.entries(scan.results).map(([key, check]) => {
        const statusBadge = check.status === 'pass'
            ? '<span class="badge badge-clean-pass"><i class="mdi mdi-check"></i> PASS</span>'
            : (check.status === 'warning'
                ? '<span class="badge badge-clean-warn"><i class="mdi mdi-alert"></i> WARNING</span>'
                : '<span class="badge badge-clean-danger"><i class="mdi mdi-close"></i> CRITICAL</span>');

        return `
            <tr>
                <td>
                    <div class="security-param-title">${escapeHtml(check.title || key)}</div>
                    <div class="security-param-sub">Parameter ID: <code>${escapeHtml(key)}</code></div>
                </td>
                <td><span class="badge badge-clean-info">${escapeHtml(check.category || 'Core')}</span></td>
                <td>${statusBadge}</td>
                <td>
                    <div class="security-finding-text">${escapeHtml(check.detail || '')}</div>
                    <div class="security-rec-text">
                        <i class="mdi mdi-lightbulb-on-outline mr-1"></i> ${escapeHtml(check.recommended || '')}
                    </div>
                </td>
            </tr>
        `;
    }).join('');
}

function renderThreatAlerts(alerts) {
    const container = document.getElementById('threatAlertsContainer');
    if (!container) return;

    if (!alerts.length) {
        container.innerHTML = `
            <div class="text-center py-5 text-muted">
                <i class="mdi mdi-shield-check text-success" style="font-size: 3rem;"></i>
                <p class="mt-2 mb-0">No threat anomalies detected. All auth, POS refund, and HTTP traffic metrics are clean.</p>
            </div>
        `;
        return;
    }

    container.innerHTML = alerts.map(alert => {
        const sevClass = (alert.severity === 'critical' || alert.severity === 'high')
            ? 'badge-clean-danger'
            : (alert.severity === 'medium' ? 'badge-clean-warn' : 'badge-clean-info');

        const abuseBadge = alert.metadata && alert.metadata.abuseipdb
            ? `<span class="badge badge-clean-warn mr-1">Abuse Score: ${escapeHtml(alert.metadata.abuseipdb.confidence_score ?? 0)}%</span>`
            : '';

        const notesHtml = alert.resolution_notes
            ? `<div class="clean-threat-note"><i class="mdi mdi-note-text-outline mr-1"></i> Note: ${escapeHtml(alert.resolution_notes)}</div>`
            : '';

        return `
            <div class="clean-threat-item" id="threatCard_${alert.id}">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div class="clean-threat-title">${escapeHtml(alert.title)}</div>
                    <div class="d-flex align-items-center gap-2">
                        ${abuseBadge}
                        <span class="badge ${sevClass}">${escapeHtml((alert.severity || 'info').toUpperCase())}</span>
                    </div>
                </div>
                <div class="clean-threat-desc">${escapeHtml(alert.description)}</div>
                ${notesHtml}
                <div class="d-flex justify-content-between align-items-center pt-2 border-top border-dark flex-wrap gap-2">
                    <div class="clean-threat-meta">
                        <span><i class="mdi mdi-ip-network-outline"></i> ${escapeHtml(alert.source_ip || '127.0.0.1')}</span>
                        ${alert.affected_user ? `<span><i class="mdi mdi-account-outline"></i> ${escapeHtml(alert.affected_user)}</span>` : ''}
                    </div>
                    <div class="threat-action-slot d-flex align-items-center gap-1 flex-wrap">${buildTriageSlotHtml(alert)}</div>
                </div>
            </div>
        `;
    }).join('');
}

function buildTriageSlotHtml(alert) {
    const sourceIp = String(alert.source_ip || '');
    const isValidIp = /^(\d{1,3}\.){3}\d{1,3}$|^[a-fA-F0-9:]+$/.test(sourceIp);
    const isBlocked = isValidIp && activeBlockedIpSet.has(sourceIp);
    const canBlockIp = isValidIp && sourceIp !== currentAdminIp;

    const ipBtn = isBlocked
        ? '<span class="badge badge-clean-danger mr-1"><i class="mdi mdi-shield-lock"></i> IP Blocked</span>'
        : (canBlockIp
            ? `<button class="btn btn-sm btn-outline-danger btn-block-ip mr-1" data-ip="${escapeHtml(sourceIp)}" data-reason="${escapeHtml(alert.title || 'Blocked threat IP')}" title="Block this IP immediately (HTTP 403)"><i class="mdi mdi-cancel"></i> Block IP</button>`
            : '');

    const accountTypes = ['concurrent_session', 'insider_fraud', 'suspicious_refund', 'off_hours'];
    const uid = alert.metadata && alert.metadata.user_id ? alert.metadata.user_id : '';
    const hasAccount = accountTypes.includes(alert.threat_type) && (uid || alert.affected_user);
    const accountBtns = hasAccount
        ? `<button class="btn btn-sm btn-outline-warning btn-kick-sessions mr-1" data-user-id="${escapeHtml(uid)}" data-user-query="${escapeHtml(alert.affected_user || '')}" title="Force logout active sessions"><i class="mdi mdi-account-off-outline"></i> Kick Sessions</button>`
          + `<button class="btn btn-sm btn-outline-danger btn-suspend-user mr-1" data-user-id="${escapeHtml(uid)}" data-user-query="${escapeHtml(alert.affected_user || '')}" title="Suspend account and terminate sessions"><i class="mdi mdi-account-lock-outline"></i> Suspend</button>`
        : '';

    if (alert.status === 'resolved' || alert.status === 'dismissed') {
        return `${ipBtn}${accountBtns}<span class="badge badge-clean-pass"><i class="mdi mdi-check"></i> ${escapeHtml(alert.status)}</span>`;
    }

    const invBadge = alert.status === 'investigating'
        ? '<span class="badge badge-clean-warn mr-1"><i class="mdi mdi-magnify"></i> Investigating</span>'
        : `<button class="btn btn-sm btn-outline-warning btn-triage-alert mr-1" data-id="${alert.id}" data-status="investigating"><i class="mdi mdi-magnify"></i> Investigate</button>`;

    return `
        ${ipBtn}
        ${accountBtns}
        ${invBadge}
        <button class="btn btn-sm btn-outline-success btn-triage-alert mr-1" data-id="${alert.id}" data-status="resolved"><i class="mdi mdi-check"></i> Resolve</button>
        <button class="btn btn-sm btn-outline-secondary btn-triage-alert" data-id="${alert.id}" data-status="dismissed"><i class="mdi mdi-close"></i> Dismiss</button>
    `;
}

function renderTrafficEvents(events) {
    const tbody = document.getElementById('trafficEventsBody');
    if (!tbody) return;

    if (!events.length) {
        tbody.innerHTML = `<tr><td colspan="3" class="text-center py-4 text-muted">No suspicious HTTP probes captured in last 24h.</td></tr>`;
        return;
    }

    tbody.innerHTML = events.map(ev => {
        const badgeClass = (ev.severity === 'critical' || ev.severity === 'high') ? 'badge-clean-danger' : 'badge-clean-warn';
        return `
            <tr>
                <td>
                    <span class="badge ${badgeClass}">${escapeHtml((ev.threat_category || '').toUpperCase())}</span>
                    <div class="security-param-sub mt-1">${escapeHtml(ev.method)} ${escapeHtml((ev.path || '').slice(0, 35))}</div>
                </td>
                <td><span class="security-param-sub">${escapeHtml(ev.ip_address)}</span></td>
                <td><span class="security-param-sub">${escapeHtml(ev.status_code)}</span></td>
            </tr>
        `;
    }).join('');
}

function renderOwaspMatrix(score, items) {
    const overallBadge = document.getElementById('owaspOverallBadge');
    if (overallBadge) {
        overallBadge.innerHTML = `<i class="mdi mdi-check-all"></i> Overall Compliance: ${score}%`;
    }

    const tbody = document.getElementById('owaspMatrixBody');
    if (!tbody) return;

    tbody.innerHTML = items.map(item => `
        <tr>
            <td><span class="badge badge-clean-info font-weight-bold">${escapeHtml(item.id)}</span></td>
            <td>
                <div class="security-param-title">${escapeHtml(item.title)}</div>
                <div class="security-param-sub">${escapeHtml(item.description)}</div>
            </td>
            <td>
                <span class="badge ${item.status === 'pass' ? 'badge-clean-pass' : 'badge-clean-warn'}">
                    <i class="mdi ${item.status === 'pass' ? 'mdi-check' : 'mdi-alert'}"></i> ${escapeHtml(item.compliance)}
                </span>
            </td>
            <td><div class="security-finding-text mb-0">${escapeHtml(item.details)}</div></td>
        </tr>
    `).join('');
}

function formatExistingMarkdownMessages() {
    document.querySelectorAll('.msg-ai[data-raw-markdown]').forEach(el => {
        const raw = el.getAttribute('data-raw-markdown');
        const target = el.querySelector('.advisor-markdown-target');
        if (raw && target) {
            target.innerHTML = renderMarkdown(raw);
        }
    });
}

function renderMarkdown(text) {
    return escapeHtml(text)
        .replace(/```([\s\S]*?)```/g, '<pre><code>$1</code></pre>')
        .replace(/`([^`]+)`/g, '<code>$1</code>')
        .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
        .replace(/### (.*?)(\r?\n|$)/g, '<h5 class="text-white font-weight-bold mb-2">$1</h5>')
        .replace(/^\* (.*?)$/gm, '• $1')
        .replace(/\r?\n\r?\n/g, '<br><br>')
        .replace(/\r?\n/g, '<br>');
}

function escapeHtml(string) {
    return String(string ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function notifySuccess(msg) {
    if (window.ToastUtils && typeof ToastUtils.showSuccess === 'function') {
        ToastUtils.showSuccess(msg);
    }
}

function notifyError(msg) {
    if (window.ToastUtils && typeof ToastUtils.showError === 'function') {
        ToastUtils.showError(msg);
    }
}

/**
 * 6. Real-Time 5-Second Live Telemetry Polling (No Manual Reload Required)
 */
function initLiveFeedPolling() {
    const toggleBtn = document.getElementById('btnLiveFeedToggle');
    const labelEl = document.getElementById('liveFeedLabel');
    const clockEl = document.getElementById('liveFeedClock');
    if (!toggleBtn) return;

    let liveEnabled = localStorage.getItem(LIVE_STORAGE_KEY) !== 'paused';
    let inFlight = false;

    const syncToggleUi = () => {
        toggleBtn.classList.toggle('active', liveEnabled);
        if (labelEl) labelEl.innerText = liveEnabled ? 'Live' : 'Paused';
    };

    const pollOnce = () => {
        if (!liveEnabled || document.hidden || inFlight || isLivePollingPausedByAction) return;
        inFlight = true;

        fetch('/security/api/overview', {
            headers: { 'Accept': 'application/json' }
        })
        .then(res => (res.ok ? res.json() : null))
        .then(data => {
            if (!data || !data.success) return;

            if (data.current_admin_ip) {
                currentAdminIp = data.current_admin_ip;
            }
            if (Array.isArray(data.blocked_ips)) {
                activeBlockedIpSet = new Set(data.blocked_ips.map(b => b.ip_address));
                renderBlockedIps(data.blocked_ips);
            }
            if (data.kpis) {
                updateKpis({
                    healthScore: data.kpis.health_score,
                    passedChecks: data.kpis.passed_checks,
                    totalChecks: data.kpis.total_checks,
                    activeAlerts: data.kpis.active_alerts,
                    owaspScore: data.kpis.owasp_score
                });
            }
            if (Array.isArray(data.alerts)) {
                renderThreatAlerts(data.alerts);
            }
            if (Array.isArray(data.traffic)) {
                renderTrafficEvents(data.traffic);
            }
            if (Array.isArray(data.recent_logs)) {
                renderAuditLogs(data.recent_logs);
            }
            if (clockEl && data.server_time) {
                clockEl.innerText = data.server_time;
            }
        })
        .catch(() => {
            // Silent retry on transient poll failure
        })
        .finally(() => {
            inFlight = false;
        });
    };

    syncToggleUi();
    toggleBtn.addEventListener('click', function () {
        liveEnabled = !liveEnabled;
        localStorage.setItem(LIVE_STORAGE_KEY, liveEnabled ? 'live' : 'paused');
        syncToggleUi();
        if (liveEnabled) {
            pollOnce();
        }
    });

    setInterval(pollOnce, 5000);
}

/**
 * 7. Active Defense Countermeasures (Block IP / Unblock IP / Kick Sessions / Suspend User)
 */
function initCountermeasureActions() {
    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    const blockIpRequest = (ip, reason) => {
        if (!ip) return;
        if (!window.confirm(`Block IP ${ip} immediately? All future requests from this IP will receive HTTP 403.`)) return;

        isLivePollingPausedByAction = true;
        fetch('/security/api/countermeasures/block-ip', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json'
            },
            body: JSON.stringify({ ip_address: ip, reason: reason || 'Blocked via CyberShield' })
        })
        .then(res => res.json().then(body => ({ ok: res.ok, body })))
        .then(({ ok, body }) => {
            if (ok && body.success) {
                if (Array.isArray(body.blocked_ips)) {
                    activeBlockedIpSet = new Set(body.blocked_ips.map(b => b.ip_address));
                    renderBlockedIps(body.blocked_ips);
                }
                notifySuccess(body.message || `Blocked IP ${ip}.`);
                triggerImmediateOverviewRefresh();
            } else {
                notifyError(body.message || 'Could not block IP address.');
            }
        })
        .catch(() => notifyError('Failed to execute IP block countermeasure.'))
        .finally(() => {
            isLivePollingPausedByAction = false;
        });
    };

    // Manual IP Block Form
    const manualForm = document.getElementById('manualBlockIpForm');
    if (manualForm) {
        manualForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const input = document.getElementById('manualBlockIpInput');
            const ip = input?.value.trim() || '';
            if (!ip) return;
            blockIpRequest(ip, 'Manually blocked from Active IP Blocklist');
            if (input) input.value = '';
        });
    }

    // Delegated click handler across entire CyberShield shell (alerts, blocklist, traffic modal)
    document.addEventListener('click', function (e) {
        const blockBtn = e.target.closest('.btn-block-ip');
        if (blockBtn) {
            blockIpRequest(blockBtn.getAttribute('data-ip'), blockBtn.getAttribute('data-reason'));
            return;
        }

        const unblockBtn = e.target.closest('.btn-unblock-ip');
        if (unblockBtn) {
            const id = unblockBtn.getAttribute('data-id');
            if (!id) return;
            unblockBtn.disabled = true;

            fetch(`/security/api/countermeasures/block-ip/${id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken(),
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    if (Array.isArray(data.blocked_ips)) {
                        activeBlockedIpSet = new Set(data.blocked_ips.map(b => b.ip_address));
                        renderBlockedIps(data.blocked_ips);
                    }
                    notifySuccess(data.message || 'IP unblocked.');
                    triggerImmediateOverviewRefresh();
                } else {
                    unblockBtn.disabled = false;
                    notifyError(data.message || 'Failed to unblock IP.');
                }
            })
            .catch(() => {
                unblockBtn.disabled = false;
                notifyError('Failed to unblock IP.');
            });
            return;
        }

        const kickBtn = e.target.closest('.btn-kick-sessions');
        if (kickBtn) {
            const userId = kickBtn.getAttribute('data-user-id') || '';
            const userQuery = kickBtn.getAttribute('data-user-query') || '';
            if (!window.confirm(`Force-logout all active sessions for ${userQuery || 'this account'}?`)) return;

            kickBtn.disabled = true;
            fetch('/security/api/countermeasures/kick-sessions', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    user_id: userId ? Number(userId) : null,
                    user_query: userQuery
                })
            })
            .then(res => res.json().then(body => ({ ok: res.ok, body })))
            .then(({ ok, body }) => {
                kickBtn.disabled = false;
                if (ok && body.success) {
                    notifySuccess(body.message || 'Active sessions terminated.');
                    triggerImmediateOverviewRefresh();
                } else {
                    notifyError(body.message || 'Could not terminate sessions.');
                }
            })
            .catch(() => {
                kickBtn.disabled = false;
                notifyError('Session revocation request failed.');
            });
            return;
        }

        const suspendBtn = e.target.closest('.btn-suspend-user');
        if (suspendBtn) {
            const userId = suspendBtn.getAttribute('data-user-id') || '';
            const userQuery = suspendBtn.getAttribute('data-user-query') || '';
            if (!window.confirm(`Suspend ${userQuery || 'this account'} immediately and kick all active sessions?`)) return;

            suspendBtn.disabled = true;
            fetch('/security/api/countermeasures/suspend-user', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    user_id: userId ? Number(userId) : null,
                    user_query: userQuery
                })
            })
            .then(res => res.json().then(body => ({ ok: res.ok, body })))
            .then(({ ok, body }) => {
                suspendBtn.disabled = false;
                if (ok && body.success) {
                    notifySuccess(body.message || 'User account suspended.');
                    triggerImmediateOverviewRefresh();
                } else {
                    notifyError(body.message || 'Could not suspend account.');
                }
            })
            .catch(() => {
                suspendBtn.disabled = false;
                notifyError('Account suspension request failed.');
            });
        }
    });
}

function triggerImmediateOverviewRefresh() {
    fetch('/security/api/overview', { headers: { 'Accept': 'application/json' } })
        .then(res => (res.ok ? res.json() : null))
        .then(data => {
            if (!data || !data.success) return;
            if (Array.isArray(data.blocked_ips)) {
                activeBlockedIpSet = new Set(data.blocked_ips.map(b => b.ip_address));
                renderBlockedIps(data.blocked_ips);
            }
            if (Array.isArray(data.alerts)) renderThreatAlerts(data.alerts);
            if (Array.isArray(data.traffic)) renderTrafficEvents(data.traffic);
            if (Array.isArray(data.recent_logs)) renderAuditLogs(data.recent_logs);
        })
        .catch(() => {});
}

/**
 * 8. Full HTTP Traffic Sensor Log Viewer Modal (Searchable & Paginated)
 */
function initTrafficModal() {
    const openBtn = document.getElementById('btnOpenTrafficModal');
    const closeBtn = document.getElementById('btnCloseTrafficModal');
    const modal = document.getElementById('trafficLogsModal');
    const refreshBtn = document.getElementById('btnRefreshTrafficModal');
    const searchInput = document.getElementById('trafficFilterSearch');
    const catSelect = document.getElementById('trafficFilterCategory');
    const sevSelect = document.getElementById('trafficFilterSeverity');
    const prevBtn = document.getElementById('btnTrafficPrevPage');
    const nextBtn = document.getElementById('btnTrafficNextPage');
    const tbody = document.getElementById('trafficModalTableBody');
    const summaryEl = document.getElementById('trafficModalSummary');

    if (!openBtn || !modal) return;

    // Portal modal to document.body so parent tab/card stacking contexts never clip or bleed through
    if (modal.parentNode !== document.body) {
        document.body.appendChild(modal);
    }

    let currentPage = 1;
    let lastPage = 1;

    const loadPage = (page = 1) => {
        currentPage = page;
        if (searchInput && searchInput.value === 'null') {
            searchInput.value = '';
        }
        const params = new URLSearchParams({
            page: String(page),
            per_page: '20',
            search: searchInput?.value.trim() || '',
            category: catSelect?.value || '',
            severity: sevSelect?.value || ''
        });

        if (tbody) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted"><i class="mdi mdi-loading mdi-spin mr-1"></i> Loading HTTP traffic logs...</td></tr>';
        }

        fetch(`/security/api/traffic?${params.toString()}`, {
            headers: { 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(data => {
            if (!data.success || !data.events) return;
            const pager = data.events;
            const rows = pager.data || [];
            lastPage = pager.last_page || 1;
            const blockedList = new Set(data.blocked_ips || []);
            const adminIp = data.current_admin_ip || currentAdminIp;

            if (summaryEl) {
                summaryEl.innerText = `Showing ${pager.from || 0}–${pager.to || 0} of ${pager.total || 0} HTTP probe event(s) (Page ${pager.current_page || 1}/${lastPage})`;
            }
            if (prevBtn) prevBtn.disabled = currentPage <= 1;
            if (nextBtn) nextBtn.disabled = currentPage >= lastPage;

            if (!tbody) return;
            if (!rows.length) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No matching HTTP traffic events found.</td></tr>';
                return;
            }

            tbody.innerHTML = rows.map(ev => {
                const sevClass = (ev.severity === 'critical' || ev.severity === 'high') ? 'badge-clean-danger' : 'badge-clean-warn';
                const ip = ev.ip_address || '';
                const isBlocked = blockedList.has(ip);
                const actionHtml = isBlocked
                    ? '<span class="badge badge-clean-danger">Blocked</span>'
                    : (ip && ip !== adminIp
                        ? `<button type="button" class="btn btn-sm btn-outline-danger btn-block-ip" data-ip="${escapeHtml(ip)}" data-reason="HTTP ${escapeHtml(ev.threat_category || 'probe')}"><i class="mdi mdi-cancel"></i> Block</button>`
                        : '<span class="text-muted small">Your IP</span>');

                const timestamp = ev.created_at ? new Date(ev.created_at).toLocaleString() : '--';
                return `
                    <tr>
                        <td><small class="text-muted">${escapeHtml(timestamp)}</small></td>
                        <td>
                            <span class="badge ${sevClass}">${escapeHtml((ev.threat_category || '').toUpperCase())}</span>
                            <div class="security-param-sub mt-1">${escapeHtml((ev.severity || '').toUpperCase())}</div>
                        </td>
                        <td><code>${escapeHtml(ev.method || 'GET')} ${escapeHtml((ev.path || '').slice(0, 48))}</code></td>
                        <td>
                            <div class="security-finding-text mb-0">${escapeHtml(ev.payload_snippet || '')}</div>
                            <div class="security-param-sub">${escapeHtml((ev.user_agent || '').slice(0, 65))}</div>
                        </td>
                        <td><code>${escapeHtml(ip)}</code></td>
                        <td><span class="security-param-sub">${escapeHtml(ev.status_code)}</span></td>
                        <td>${actionHtml}</td>
                    </tr>
                `;
            }).join('');
        })
        .catch(() => {
            if (tbody) tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-danger">Failed to load HTTP traffic logs.</td></tr>';
        });
    };

    const closeModal = () => {
        modal.style.display = 'none';
        document.body.style.overflow = '';
    };

    openBtn.addEventListener('click', () => {
        if (searchInput && searchInput.value === 'null') {
            searchInput.value = '';
        }
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        loadPage(1);
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && modal.style.display === 'flex') {
            closeModal();
        }
    });
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', e => {
        if (e.target === modal) closeModal();
    });
    if (refreshBtn) refreshBtn.addEventListener('click', () => loadPage(1));
    if (catSelect) catSelect.addEventListener('change', () => loadPage(1));
    if (sevSelect) sevSelect.addEventListener('change', () => loadPage(1));
    if (searchInput) {
        searchInput.addEventListener('keydown', e => {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadPage(1);
            }
        });
    }
    if (prevBtn) prevBtn.addEventListener('click', () => loadPage(Math.max(1, currentPage - 1)));
    if (nextBtn) nextBtn.addEventListener('click', () => loadPage(Math.min(lastPage, currentPage + 1)));
}

function renderAuditLogs(logs) {
    const tbody = document.getElementById('auditTrailBody');
    if (!tbody) return;

    if (!logs.length) {
        tbody.innerHTML = '<tr><td colspan="3" class="text-center py-4 text-muted">No recent activity logs recorded.</td></tr>';
        return;
    }

    tbody.innerHTML = logs.map(log => {
        const badgeClass = log.action === 'failed_login' ? 'badge-clean-danger' : 'badge-clean-info';
        const label = String(log.action || 'Event').replace(/_/g, ' ');
        const formatted = label.charAt(0).toUpperCase() + label.slice(1);
        return `
            <tr>
                <td>
                    <div class="font-weight-bold text-white">${escapeHtml(log.user_name || 'System')}</div>
                    <small class="text-muted">${escapeHtml(log.ip_address || '127.0.0.1')}</small>
                </td>
                <td><span class="badge ${badgeClass}">${escapeHtml(formatted)}</span></td>
                <td><small class="text-muted">${escapeHtml(log.time_label || '--:--')}</small></td>
            </tr>
        `;
    }).join('');
}

function renderBlockedIps(items) {
    const listEl = document.getElementById('blockedIpsList');
    const countBadge = document.getElementById('blockedIpsCountBadge');
    if (countBadge) {
        countBadge.innerText = `${items.length} Blocked`;
    }
    if (!listEl) return;

    if (!items.length) {
        listEl.innerHTML = '<div class="text-center py-2 text-muted small">No IPs currently blocked. Click "Block IP" on any threat or enter one above.</div>';
        return;
    }

    listEl.innerHTML = items.map(item => `
        <div class="blocked-ip-row">
            <div>
                <div class="font-weight-bold text-white">${escapeHtml(item.ip_address)}</div>
                <div class="security-param-sub">${escapeHtml((item.reason || 'Manual block').slice(0, 42))}</div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-success btn-unblock-ip" data-id="${item.id}">
                <i class="mdi mdi-lock-open-outline"></i> Unblock
            </button>
        </div>
    `).join('');
}
