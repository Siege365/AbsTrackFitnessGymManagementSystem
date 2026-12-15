/**
 * CyberShield AI Security Assessment Subsystem JavaScript
 * AbsTrack Fitness Gym Management System
 */

document.addEventListener('DOMContentLoaded', function () {
    initFontScaleControls();
    initTabNavigation();
    initScanButton();
    initThreatAnalysis();
    initAdvisorConsole();
    initAlertActions();
    formatExistingMarkdownMessages();
});

const TAB_STORAGE_KEY = 'cybershield_active_tab';
const SCALE_STORAGE_KEY = 'cybershield_font_scale';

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
    if (alert.status === 'resolved' || alert.status === 'dismissed') {
        return `<span class="badge badge-clean-pass"><i class="mdi mdi-check"></i> ${escapeHtml(alert.status)}</span>`;
    }

    const invBadge = alert.status === 'investigating'
        ? '<span class="badge badge-clean-warn mr-1"><i class="mdi mdi-magnify"></i> Investigating</span>'
        : `<button class="btn btn-sm btn-outline-warning btn-triage-alert mr-1" data-id="${alert.id}" data-status="investigating"><i class="mdi mdi-magnify"></i> Investigate</button>`;

    return `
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
