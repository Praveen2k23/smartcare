const API_URL       = '../api/get_device_data.php?scope=students';
const POLL_INTERVAL = 3000;   // 3 s live updates

let allStudents      = [];
let filteredStudents = [];
let currentFilter    = 'all';
let pollTimer        = null;
let currentStudentId = null;


function escHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// "throwing" was missing in v1.5.0 — now included
function formatBehavior(b) {
    const map = {
        calm:            'Calm',
        focused_play:    'Focused Play',
        self_regulation: 'Self-Regulation',
        agitation:       'Agitation',
        aggressive:      'Aggressive',
        throwing:        'Throwing',
    };
    return map[b] || 'Calm';
}

function getBehaviorColor(b) {
    const map = {
        calm:            { bg:'rgba(59,130,246,0.2)',  text:'#93c5fd', icon:'😌' },
        focused_play:    { bg:'rgba(16,185,129,0.2)',  text:'#6ee7b7', icon:'🎯' },
        self_regulation: { bg:'rgba(139,92,246,0.2)',  text:'#c4b5fd', icon:'🔄' },
        agitation:       { bg:'rgba(249,115,22,0.2)',  text:'#fdba74', icon:'⚡' },
        aggressive:      { bg:'rgba(239,68,68,0.2)',   text:'#fca5a5', icon:'🔴' },
        throwing:        { bg:'rgba(234,179,8,0.2)',   text:'#fde047', icon:'🎯' },
    };
    return map[b] || { bg:'rgba(100,116,139,0.2)', text:'#94a3b8', icon:'❓' };
}

function formatTime(datetimeStr) {
    if (!datetimeStr) return '—';
    const d = new Date(datetimeStr);
    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

function getBatteryIcon(pct) {
    if (pct > 75) return 'fa-battery-full';
    if (pct > 50) return 'fa-battery-three-quarters';
    if (pct > 25) return 'fa-battery-half';
    if (pct > 10) return 'fa-battery-quarter';
    return 'fa-battery-empty';
}

function getSignalIcon(signal) {
    const m = {
        Excellent:'fa-signal', Strong:'fa-signal', Good:'fa-signal',
        Medium:'fa-signal',    Weak:'fa-signal',   None:'fa-wifi-slash',
        Offline:'fa-wifi-slash'
    };
    return m[signal] || 'fa-signal';
}


// ERROR BANNER  

function showFetchError() {
    const el = document.getElementById('fetchError');
    if (el) el.style.display = 'block';
}
function hideFetchError() {
    const el = document.getElementById('fetchError');
    if (el) el.style.display = 'none';
}


// FETCH

async function fetchStudents() {
    try {
        const res  = await fetch(API_URL + '&_t=' + Date.now()); // cache bust
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (json.status !== 'ok') throw new Error(json.message || 'API error');

        allStudents = json.data;
        applySearchAndFilter();

        // Silently refresh detail panel if open
        if (currentStudentId !== null) {
            const updated = allStudents.find(s => s.id === currentStudentId);
            if (updated) refreshDetailPanel(updated);
        }

        updateStatusBar(json.data);
        hideFetchError();

    } catch (err) {
        console.error('SmartCare | fetch error:', err);
        showFetchError();
    }
}


// STATUS BAR

function updateStatusBar(students) {
    const online  = students.filter(s =>
        ['online','active','low_battery'].includes(s.deviceStatus)).length;
    const offline = students.filter(s =>
        ['offline','inactive'].includes(s.deviceStatus)).length;

    const onlineEl  = document.getElementById('devicesOnline');
    const offlineEl = document.getElementById('devicesOffline');
    if (onlineEl)  onlineEl.textContent  = online;
    if (offlineEl) offlineEl.textContent = offline;
}


// SEARCH & FILTER 

function searchStudents() {
    const clearBtn = document.getElementById('clearSearch');
    const term     = document.getElementById('studentSearch')?.value || '';
    if (clearBtn) clearBtn.style.display = term ? 'block' : 'none';
    applySearchAndFilter();
}

function clearSearch() {
    const input    = document.getElementById('studentSearch');
    const clearBtn = document.getElementById('clearSearch');
    if (input)    input.value = '';
    if (clearBtn) clearBtn.style.display = 'none';
    applySearchAndFilter();
}

function filterStudents(filter) {
    currentFilter = filter;
    document.querySelectorAll('.action-btn-sm').forEach(btn => btn.classList.remove('active'));
    if (event && event.target) event.target.closest('.action-btn-sm')?.classList.add('active');
    applySearchAndFilter();
}

function applySearchAndFilter() {
    const term = (document.getElementById('studentSearch')?.value || '').toLowerCase();
    filteredStudents = allStudents.filter(s => {
        const matchSearch = !term
            || s.name.toLowerCase().includes(term)
            || (s.condition || '').toLowerCase().includes(term)
            || (s.device    || '').toLowerCase().includes(term);
        const matchFilter = currentFilter === 'all'
            || (currentFilter === 'active'  && s.status === 'active')
            || (currentFilter === 'offline' && s.status !== 'active')
            || (currentFilter === 'alert'   && s.alertsToday > 0);
        return matchSearch && matchFilter;
    });
    renderStudents(filteredStudents);
}


// smart DOM diff, no flicker

function renderStudents(students) {
    const grid      = document.getElementById('studentsGrid');
    const noResults = document.getElementById('noResults');
    if (!grid) return;

    if (students.length === 0) {
        grid.style.display = 'none';
        if (noResults) noResults.style.display = 'block';
        return;
    }
    grid.style.display = 'grid';
    if (noResults) noResults.style.display = 'none';

    const existingIds = [...grid.querySelectorAll('[data-student-id]')]
                            .map(el => parseInt(el.dataset.studentId));
    const newIds      = students.map(s => s.id);
    const needFullDraw = existingIds.length !== newIds.length ||
                         existingIds.some((id, i) => id !== newIds[i]);

    if (needFullDraw) {
        grid.innerHTML = students.map(s => buildCardHTML(s)).join('');
    } else {
        students.forEach(student => updateCardLive(student));
    }
}

// Full card HTML 
function buildCardHTML(student) {
    const batteryIcon  = getBatteryIcon(student.battery);
    const batteryClass = student.battery <= 20 ? 'style="color:#f97316"' : '';
    const signalIcon   = getSignalIcon(student.signal);
    const bColor       = getBehaviorColor(student.latestBehavior);

    return `
    <div class="student-card" data-student-id="${student.id}"
         style="--student-color:${student.color}"
         onclick="viewStudentDetail(${student.id})">

        <div class="student-card-header">
            <div class="student-card-avatar" style="background:${student.color}">
                ${student.initials}
            </div>
            <div class="student-card-info">
                <h3>${escHtml(student.name)}</h3>
                <div class="student-card-meta">
                    <span class="meta-tag">${student.age} yrs</span>
                    <span class="meta-tag">${escHtml(student.condition)}</span>
                </div>
            </div>
        </div>

        <div class="live-behavior-bar" data-behavior-bar="${student.id}"
             style="margin:10px 0 6px;display:flex;align-items:center;gap:8px;">
            <span style="font-size:11px;color:var(--text-secondary)">Current:</span>
            <span class="behavior-pill" data-behavior-pill="${student.id}"
                  style="display:inline-block;padding:3px 10px;border-radius:20px;
                         font-size:11px;font-weight:700;background:${bColor.bg};
                         color:${bColor.text};">
                ${bColor.icon} ${formatBehavior(student.latestBehavior)}
            </span>
            <span style="font-size:10px;color:var(--text-secondary)"
                  data-behavior-time="${student.id}">live</span>
        </div>

        <div class="student-card-stats">
            <div class="mini-stat-card">
                <div class="mini-stat-value" data-stat-activity="${student.id}">${student.todayActivity}</div>
                <div class="mini-stat-label">Activity</div>
            </div>
            <div class="mini-stat-card">
                <div class="mini-stat-value" data-stat-positive="${student.id}">${student.positiveBehavior}%</div>
                <div class="mini-stat-label">Positive</div>
            </div>
            <div class="mini-stat-card">
                <div class="mini-stat-value" data-stat-alerts="${student.id}">${student.alertsToday}</div>
                <div class="mini-stat-label">Alerts</div>
            </div>
        </div>

        <div class="student-card-footer">
            <div class="student-status-indicator">
                <span class="status-dot ${student.status}" data-status-dot="${student.id}"></span>
                <span data-status-label="${student.id}">
                    ${student.status === 'active' ? 'Active Now' : 'Offline'}
                </span>
            </div>
            <button class="view-btn"
                onclick="event.stopPropagation(); viewStudentDetail(${student.id})">
                View Details
            </button>
        </div>

        <div style="font-size:12px;color:var(--text-secondary);margin-top:12px;">
            <i class="fas fa-microchip"></i> ${escHtml(student.device)}
            &nbsp;•&nbsp;
            <i class="fas ${batteryIcon}" data-battery-icon="${student.id}" ${batteryClass}></i>
            <span data-battery-pct="${student.id}">${student.battery}</span>%
            &nbsp;•&nbsp;
            <i class="fas ${signalIcon}"></i> ${escHtml(student.signal)}
        </div>
    </div>`;
}

// Live card patch
function updateCardLive(student) {
    const id = student.id;

    // Behavior pill — animate on change
    const pill = document.querySelector(`[data-behavior-pill="${id}"]`);
    if (pill) {
        const bColor = getBehaviorColor(student.latestBehavior);
        const label  = `${bColor.icon} ${formatBehavior(student.latestBehavior)}`;
        if (pill.textContent.trim() !== label.trim()) {
            pill.textContent      = label;
            pill.style.background = bColor.bg;
            pill.style.color      = bColor.text;
            pill.style.transform  = 'scale(1.12)';
            pill.style.transition = 'transform 0.2s ease';
            setTimeout(() => { pill.style.transform = 'scale(1)'; }, 200);
        }
    }


    // last_ping can be 30–60 s behind real time
    const timeEl = document.querySelector(`[data-behavior-time="${id}"]`);
    if (timeEl) {
        if (student.lastPing && student.deviceStatus !== 'offline') {
            const diffSec = Math.floor((Date.now() - new Date(student.lastPing).getTime()) / 1000);
            if (diffSec < 10)        timeEl.textContent = 'live';
            else if (diffSec < 60)   timeEl.textContent = diffSec + 's ago';
            else                     timeEl.textContent = Math.floor(diffSec / 60) + 'm ago';
        } else {
            timeEl.textContent = student.deviceStatus === 'offline' ? 'offline' : '—';
        }
    }

    // Stats
    const actEl = document.querySelector(`[data-stat-activity="${id}"]`);
    if (actEl) actEl.textContent = student.todayActivity;

    const posEl = document.querySelector(`[data-stat-positive="${id}"]`);
    if (posEl) posEl.textContent = student.positiveBehavior + '%';

    const altEl = document.querySelector(`[data-stat-alerts="${id}"]`);
    if (altEl) altEl.textContent = student.alertsToday;

    // Status dot + label
    const dot = document.querySelector(`[data-status-dot="${id}"]`);
    if (dot) dot.className = 'status-dot ' + student.status;

    const lbl = document.querySelector(`[data-status-label="${id}"]`);
    if (lbl) lbl.textContent = student.status === 'active' ? 'Active Now' : 'Offline';

    // Battery percentage
    const battPct = document.querySelector(`[data-battery-pct="${id}"]`);
    if (battPct) battPct.textContent = student.battery;
}


// DETAIL PANEL

function viewStudentDetail(studentId) {
    currentStudentId = studentId;
    const student = allStudents.find(s => s.id === studentId);
    if (!student) return;

    const panel = document.getElementById('studentDetailPanel');
    if (!panel) return;

    populateDetailPanel(student);
    panel.classList.add('active');
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function populateDetailPanel(student) {
    const nameEl = document.getElementById('detailStudentName');
    if (nameEl) nameEl.textContent = student.name;

    const behaviorEl = document.getElementById('latestBehavior');
    if (behaviorEl) {
        const bColor = getBehaviorColor(student.latestBehavior);
        behaviorEl.textContent = `${bColor.icon} ${formatBehavior(student.latestBehavior)}`;
        behaviorEl.className   = 'behavior-badge ' + (student.latestBehavior || 'calm');
    }

    const actEl = document.getElementById('detailActivity');
    if (actEl) actEl.textContent = student.todayActivity + ' hrs';

    const posEl = document.getElementById('detailPositive');
    if (posEl) posEl.textContent = student.positiveBehavior + '%';

    renderBehaviorBreakdown(student.behaviorBreakdown);
}

function refreshDetailPanel(student) {
    const behaviorEl = document.getElementById('latestBehavior');
    if (behaviorEl) {
        const bColor   = getBehaviorColor(student.latestBehavior);
        const newLabel = `${bColor.icon} ${formatBehavior(student.latestBehavior)}`;
        if (behaviorEl.textContent.trim() !== newLabel.trim()) {
            behaviorEl.textContent = newLabel;
            behaviorEl.className   = 'behavior-badge ' + (student.latestBehavior || 'calm');
        }
    }
    renderBehaviorBreakdown(student.behaviorBreakdown);
}

function closeDetailPanel() {
    currentStudentId = null;
    const panel = document.getElementById('studentDetailPanel');
    if (panel) panel.classList.remove('active');
}


// BEHAVIOR BREAKDOWN CHART 

function renderBehaviorBreakdown(breakdown) {
    if (!breakdown) return;
    const total = Object.values(breakdown).reduce((a, b) => a + b, 0) || 1;
    const order = ['calm','focused_play','self_regulation','agitation','aggressive','throwing'];
    const el    = document.getElementById('behaviorBreakdown');
    if (!el) return;

    el.innerHTML = order.map(key => {
        const count  = breakdown[key] || 0;
        const pct    = Math.round(count / total * 100);
        const bColor = getBehaviorColor(key);
        return `
        <div style="margin-bottom:8px;">
            <div style="display:flex;justify-content:space-between;
                        font-size:12px;margin-bottom:3px;">
                <span>${bColor.icon} ${formatBehavior(key)}</span>
                <span style="color:var(--text-secondary)">${pct}%</span>
            </div>
            <div style="background:rgba(255,255,255,0.08);border-radius:4px;
                        height:6px;overflow:hidden;">
                <div style="width:${pct}%;height:100%;background:${bColor.bg};
                            transition:width 0.4s ease;border-radius:4px;"></div>
            </div>
        </div>`;
    }).join('');
}


// start polling on page load

document.addEventListener('DOMContentLoaded', function () {
    // Fetch immediately — no blank wait on first load
    fetchStudents();

    // Start the 3-second polling loop
    if (pollTimer) clearInterval(pollTimer);
    pollTimer = setInterval(fetchStudents, POLL_INTERVAL);
});

// Pause poll when tab is hidden
document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
        clearInterval(pollTimer);
        pollTimer = null;
    } else {
        fetchStudents();  // immediate refresh on tab focus
        pollTimer = setInterval(fetchStudents, POLL_INTERVAL);
    }
});