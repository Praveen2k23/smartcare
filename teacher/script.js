const STATS_API  = '../api/get_dashboard_stats.php';
const CHART_POLL = 10000;  // refresh chart every 10 s  
const STATS_POLL = 5000;   // refresh stat cards every 5 s

let behaviorChart  = null;
let currentPeriod  = 'week';
let chartPollTimer = null;
let statsPollTimer = null;


// THEME MANAGEMENT

function updateChartTheme(theme) {
    if (!behaviorChart) return;
    const isDark = theme === 'dark';
    const tickColor = isDark ? '#94a3b8' : '#475569';
    const gridColor = isDark ? 'rgba(51,65,85,0.5)' : 'rgba(226,232,240,0.8)';
    const legendColor = isDark ? '#f1f5f9' : '#0f172a';
    const tooltipBg = isDark ? '#1e293b' : '#ffffff';
    const tooltipTitle = isDark ? '#f1f5f9' : '#0f172a';
    const tooltipBody = isDark ? '#94a3b8' : '#475569';
    const tooltipBorder = isDark ? '#334155' : '#e2e8f0';

    behaviorChart.options.plugins.legend.labels.color = legendColor;
    behaviorChart.options.plugins.tooltip.backgroundColor = tooltipBg;
    behaviorChart.options.plugins.tooltip.titleColor = tooltipTitle;
    behaviorChart.options.plugins.tooltip.bodyColor = tooltipBody;
    behaviorChart.options.plugins.tooltip.borderColor = tooltipBorder;
    behaviorChart.options.scales.y.ticks.color = tickColor;
    behaviorChart.options.scales.y.grid.color = gridColor;
    behaviorChart.options.scales.x.ticks.color = tickColor;
    behaviorChart.update();
}
window.updateChartTheme = updateChartTheme;


// NOTIFICATION PANEL

// FETCH — stats + chart + alerts

async function fetchDashboardStats(period) {
    period = period || currentPeriod;
    try {
        const res  = await fetch(`${STATS_API}?period=${period}&_=${Date.now()}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (json.status !== 'ok') throw new Error(json.message || 'API error');

        updateStatCards(json.stats);
        updateBehaviorBreakdown(json.behavior_breakdown);
        updateChart(json.trend_chart);
        updateAlerts(json.recent_alerts);
        updateLastUpdated();

    } catch (err) {
        console.warn('SMART CARE | Stats fetch failed:', err);
    }
}

function updateLastUpdated() {
    const el = document.getElementById('lastUpdated');
    if (!el) return;
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    el.textContent = `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
    el.style.color = '#10b981';
    setTimeout(() => { el.style.color = ''; }, 700);
}


// STAT CARDS

function updateStatCards(stats) {
    if (!stats) return;

    setEl('statTotalStudents', stats.total_students);

    const newMonthEl = document.getElementById('statNewThisMonth');
    if (newMonthEl) {
        const n = stats.new_this_month || 0;
        const arrow = n > 0 ? 'fa-arrow-up' : 'fa-minus';
        newMonthEl.className = 'stat-change positive';
        newMonthEl.innerHTML = `<i class="fas ${arrow}"></i><span>${n} new this month</span>`;
    }

    const posPct = stats.avg_positive_pct || 0;
    setEl('statPositivePct', posPct > 0 ? posPct + '%' : '—');
    setTrend('statPositiveTrend', stats.positive_trend,
        `${stats.positive_trend === 'up' ? '+' : '-'}${stats.positive_diff || 0}% vs yesterday`);

    setEl('statAlertsToday', stats.total_alerts_today || 0);
    setTrend('statAlertsTrend',
        stats.alert_trend === 'down' ? 'positive' : 'negative',
        `${stats.alert_diff || 0} vs yesterday`, stats.alert_trend);

    // Focus time — show in minutes if < 1h, else hours
    const focusHours = parseFloat(stats.avg_focus_hours || 0);
    let focusDisplay;
    if (focusHours === 0) {
        focusDisplay = '—';
    } else if (focusHours < 1) {
        focusDisplay = Math.round(focusHours * 60) + 'm';
    } else {
        focusDisplay = focusHours.toFixed(1) + 'h';
    }
    setEl('statFocusTime', focusDisplay);
    setTrend('statFocusTrend', stats.focus_trend,
        `${stats.focus_trend === 'up' ? '+' : '-'}${stats.focus_diff || 0}h vs yesterday`);
}

function setEl(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = (value !== null && value !== undefined) ? value : '—';
}

function setTrend(id, direction, text, overrideArrow) {
    const el = document.getElementById(id);
    if (!el) return;
    const isUp  = (overrideArrow === 'up' || direction === 'up' || direction === 'positive');
    const arrow = isUp ? 'fa-arrow-up' : 'fa-arrow-down';
    const cls   = isUp ? 'positive' : 'negative';
    el.className = 'stat-change ' + cls;
    el.innerHTML = `<i class="fas ${arrow}"></i><span>${text}</span>`;
}


// BEHAVIOR BREAKDOWN

function updateBehaviorBreakdown(breakdown) {
    if (!breakdown) return;
    const map = {
        calm:            { bar: 'progressCalm',       pct: 'pctCalm'       },
        focused_play:    { bar: 'progressFocused',    pct: 'pctFocused'    },
        self_regulation: { bar: 'progressSelfReg',    pct: 'pctSelfReg'    },
        agitation:       { bar: 'progressAgitation',  pct: 'pctAgitation'  },
        aggressive:      { bar: 'progressAggressive', pct: 'pctAggressive' },
    };
    Object.entries(map).forEach(([key, cfg]) => {
        const val   = parseFloat(breakdown[key] || 0);
        const barEl = document.getElementById(cfg.bar);
        const pctEl = document.getElementById(cfg.pct);
        if (barEl) barEl.style.width = val + '%';
        if (pctEl) pctEl.textContent = val + '%';
    });
}


// CHART

function updateChart(trend) {
    if (!behaviorChart || !trend) return;
    if (trend.labels && trend.labels.length) {
        behaviorChart.data.labels = trend.labels;
    }
    const sets = behaviorChart.data.datasets;
    if (sets[0]) sets[0].data = trend.calm          || [];
    if (sets[1]) sets[1].data = trend.focused_play   || [];
    if (sets[2]) sets[2].data = trend.self_regulation|| [];
    if (sets[3]) sets[3].data = trend.agitation      || [];
    if (sets[4]) sets[4].data = trend.aggressive     || [];
    behaviorChart.update('active');
}


// ALERTS

function updateAlerts(alerts) {
    const list = document.querySelector('.alerts-list');
    if (!list || !alerts) return;

    if (!alerts.length) {
        list.innerHTML = `
            <div style="text-align:center;padding:24px;color:var(--text-muted)">
                <i class="fas fa-check-circle" style="font-size:1.6rem;margin-bottom:8px;display:block;color:var(--success)"></i>
                No alerts today
            </div>`;
        return;
    }

    list.innerHTML = alerts.map(alert => `
        <div class="alert-card ${escHtml(alert.css_class)}">
            <div class="alert-icon"><i class="fas ${escHtml(alert.icon)}"></i></div>
            <div class="alert-content">
                <h4>${escHtml(alertTitle(alert))}</h4>
                <p>${escHtml(alert.message)}</p>
                <span class="alert-time">${escHtml(alert.time_ago)}</span>
            </div>
        </div>`).join('');
}

function alertTitle(alert) {
    const map = {
        aggressive_behavior: `High Activity — ${alert.student_name}`,
        agitation:           `Agitation — ${alert.student_name}`,
        low_battery:         `Low Battery — ${alert.device_id}`,
        device_offline:      `Device Offline — ${alert.device_id}`,
        focus_achievement:   `Focus Achievement — ${alert.student_name}`,
    };
    return map[alert.type] || alert.student_name || alert.message || 'Alert';
}

function escHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}


// NOTIFICATION BADGE — handled centrally by navbar.php on every page (see there)


// CHART INIT

function initChart() {
    const canvas = document.getElementById('behaviorChart');
    if (!canvas) return;

    const ctx = canvas.getContext('2d');
    const isDark = (localStorage.getItem('sc_theme') || 'dark') === 'dark';

    const makeGrad = (r, g, b) => {
        const g1 = ctx.createLinearGradient(0, 0, 0, 380);
        g1.addColorStop(0, `rgba(${r},${g},${b},0.28)`);
        g1.addColorStop(1, `rgba(${r},${g},${b},0.0)`);
        return g1;
    };

    const labels7 = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    const tickColor = isDark ? '#94a3b8' : '#475569';
    const gridColor = isDark ? 'rgba(51,65,85,.5)' : 'rgba(226,232,240,.8)';

    behaviorChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels7,
            datasets: [
                { label:'Calm',            data:[0,0,0,0,0,0,0], borderColor:'#3b82f6', backgroundColor:makeGrad(59,130,246),  tension:.4, fill:true, pointRadius:5, pointHoverRadius:7, pointBackgroundColor:'#3b82f6', pointBorderColor:'#fff', pointBorderWidth:2, borderWidth:3 },
                { label:'Focused Play',    data:[0,0,0,0,0,0,0], borderColor:'#8b5cf6', backgroundColor:makeGrad(139,92,246),  tension:.4, fill:true, pointRadius:5, pointHoverRadius:7, pointBackgroundColor:'#8b5cf6', pointBorderColor:'#fff', pointBorderWidth:2, borderWidth:3 },
                { label:'Self-Regulation', data:[0,0,0,0,0,0,0], borderColor:'#06b6d4', backgroundColor:makeGrad(6,182,212),   tension:.4, fill:true, pointRadius:5, pointHoverRadius:7, pointBackgroundColor:'#06b6d4', pointBorderColor:'#fff', pointBorderWidth:2, borderWidth:3 },
                { label:'Agitation',       data:[0,0,0,0,0,0,0], borderColor:'#f97316', backgroundColor:makeGrad(249,115,22),  tension:.4, fill:true, pointRadius:5, pointHoverRadius:7, pointBackgroundColor:'#f97316', pointBorderColor:'#fff', pointBorderWidth:2, borderWidth:3 },
                { label:'Aggressive',      data:[0,0,0,0,0,0,0], borderColor:'#dc2626', backgroundColor:makeGrad(220,38,38),   tension:.4, fill:true, pointRadius:5, pointHoverRadius:7, pointBackgroundColor:'#dc2626', pointBorderColor:'#fff', pointBorderWidth:2, borderWidth:3 },
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: true, position: 'top',
                    labels: { color: isDark ? '#f1f5f9' : '#0f172a', padding: 18, font: { size: 13, weight: '600', family: "'Inter',sans-serif" }, usePointStyle: true, pointStyle: 'circle' }
                },
                tooltip: {
                    backgroundColor: isDark ? '#1e293b' : '#ffffff',
                    titleColor: isDark ? '#f1f5f9' : '#0f172a',
                    bodyColor:  isDark ? '#94a3b8' : '#475569',
                    borderColor: isDark ? '#334155' : '#e2e8f0',
                    borderWidth: 1, padding: 14, displayColors: true,
                    titleFont: { size: 13, weight: 'bold' },
                    bodyFont:  { size: 12 },
                    callbacks: { label: c => c.dataset.label + ': ' + c.parsed.y.toFixed(1) + '%' }
                }
            },
            scales: {
                y: {
                    beginAtZero: true, max: 100,
                    ticks: { color: tickColor, font: { size: 11, weight: '500' }, callback: v => v + '%' },
                    grid:  { color: gridColor, drawBorder: false }
                },
                x: {
                    ticks: { color: tickColor, font: { size: 11, weight: '500' } },
                    grid:  { display: false, drawBorder: false }
                }
            },
            interaction: { intersect: false, mode: 'index' }
        }
    });
}


// PERIOD FILTER BUTTONS

function initFilterButtons() {
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const parent = this.closest('.time-filter');
            if (parent) {
                parent.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
            }
            currentPeriod = this.dataset.period || 'week';
            fetchDashboardStats(currentPeriod);
        });
    });
}


// SMOOTH SCROLL

function initSmoothScroll() {
    document.querySelectorAll('a[href^="#"]').forEach(a => {
        a.addEventListener('click', e => {
            e.preventDefault();
            const t = document.querySelector(a.getAttribute('href'));
            if (t) t.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
}


// INIT

document.addEventListener('DOMContentLoaded', function () {
    initChart();
    initFilterButtons();
    initSmoothScroll();
    fetchDashboardStats();

    // Polling — no auto-refresh labels shown to user
    chartPollTimer = setInterval(() => fetchDashboardStats(currentPeriod), CHART_POLL);
    statsPollTimer = setInterval(() => fetchDashboardStats(currentPeriod), STATS_POLL);
});

// Pause polls when tab hidden
document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
        clearInterval(chartPollTimer);
        clearInterval(statsPollTimer);
    } else {
        fetchDashboardStats(currentPeriod);
        chartPollTimer = setInterval(() => fetchDashboardStats(currentPeriod), CHART_POLL);
        statsPollTimer = setInterval(() => fetchDashboardStats(currentPeriod), STATS_POLL);
    }
});