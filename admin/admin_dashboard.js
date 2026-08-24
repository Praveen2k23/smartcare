document.addEventListener('DOMContentLoaded', () => {

  const go   = url => { window.location.href = url; };
  const $    = id  => document.getElementById(id);
  const safe = key => (typeof window[key] !== 'undefined' ? window[key] : null);

  // Admin name 
  const nameEl = $('adminNameDisplay');
  if (nameEl && safe('ADMIN_NAME')) nameEl.textContent = ADMIN_NAME;

  // Section switching 
  const sidebarLinks = document.querySelectorAll('.sidebar-link[data-section]');
  const sections     = document.querySelectorAll('.admin-section');

  sidebarLinks.forEach(btn => {
    btn.addEventListener('click', () => {
      sidebarLinks.forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      const id = btn.getAttribute('data-section');
      sections.forEach(s => s.classList.toggle('hidden', s.id !== `section-${id}`));
      if (id === 'analytics') initAnalyticsCharts();
    });
  });

  // Sidebar  other pages 
  $('btnTeacherDashboard')  ?.addEventListener('click', () => go('../teacher/teacher_dashboard.php'));
  $('btnStudentMonitor')    ?.addEventListener('click', () => go('../teacher/student_monitor.php'));
  $('btnLearningActivities')?.addEventListener('click', () => go('../teacher/learning_activities.php'));
  $('btnAddStudent')        ?.addEventListener('click', () => go('../teacher/add-student.php'));
  $('btnDeviceSetup')       ?.addEventListener('click', () => go('../teacher/device_setup.php'));
  $('btnAboutSystem')       ?.addEventListener('click', () => go('../teacher/about.php'));

  // Quick actions
  $('qaTeacherDashboard')?.addEventListener('click', () => go('../teacher/teacher_dashboard.php'));
  $('qaMonitor')         ?.addEventListener('click', () => go('../teacher/student_monitor.php'));
  $('qaActivities')      ?.addEventListener('click', () => go('../teacher/learning_activities.php'));
  $('qaAddStudent')      ?.addEventListener('click', () => go('../teacher/add-student.php'));
  $('qaDeviceSetup')     ?.addEventListener('click', () => go('../teacher/device_setup.php'));

  // Logout 
  $('btnLogout')?.addEventListener('click', () => {
    if (confirm('Are you sure you want to log out?')) go('admin_logout.php');
  });

  // Chart DB dat 
  const DB_BEHAVIOR     = safe('DB_BEHAVIOR')     || [0, 0, 0, 0, 0];
  const DB_TREND_LABELS = safe('DB_TREND_LABELS') || ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
  const DB_TREND_POS    = safe('DB_TREND_POS')    || [];
  const DB_TREND_INC    = safe('DB_TREND_INC')    || [];
  const DB_ALERT_SEV    = safe('DB_ALERT_SEV')    || [0, 0, 0];

  // Shared chart options
  const baseOpts = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { labels: { color: '#e5e7eb', font: { size: 11 } } }
    },
    scales: {
      x: { ticks: { color: '#9ca3af', font: { size: 10 } }, grid: { color: 'rgba(55,65,81,0.4)' } },
      y: { ticks: { color: '#9ca3af', font: { size: 10 } }, grid: { color: 'rgba(55,65,81,0.35)' } }
    }
  };

  // Behavior distribution
  const behaviorCtx = $('adminBehaviorChart');
  if (behaviorCtx) {
    new Chart(behaviorCtx, {
      type: 'doughnut',
      data: {
        labels: ['Calm', 'Focused Play', 'Self-Regulation', 'Agitation', 'Aggressive'],
        datasets: [{
          data: DB_BEHAVIOR,
          backgroundColor: ['#3b82f6','#8b5cf6','#06b6d4','#f97316','#dc2626'],
          borderWidth: 0
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '55%',
        plugins: {
          legend: { position: 'bottom', labels: { color: '#e5e7eb', font: { size: 11 } } }
        }
      }
    });
  }

  // Weekly trend line chart
  let weeklyChart = null;
  const weeklyCtx = $('adminWeeklyChart');
  if (weeklyCtx) {
    weeklyChart = new Chart(weeklyCtx, {
      type: 'line',
      data: {
        labels: DB_TREND_LABELS,
        datasets: [
          {
            label: 'Positive %',
            data: DB_TREND_POS,
            borderColor: '#22c55e',
            backgroundColor: 'rgba(34,197,94,0.15)',
            tension: 0.4,
            fill: true,
            pointBackgroundColor: '#22c55e',
            pointRadius: 4
          },
          {
            label: 'Incidents',
            data: DB_TREND_INC,
            borderColor: '#f97316',
            backgroundColor: 'rgba(249,115,22,0.1)',
            tension: 0.4,
            fill: true,
            pointBackgroundColor: '#f97316',
            pointRadius: 4
          }
        ]
      },
      options: baseOpts
    });
  }

  // Alerts by severity bar chart
  const alertsCtx = $('adminAlertsChart');
  if (alertsCtx) {
    new Chart(alertsCtx, {
      type: 'bar',
      data: {
        labels: ['Low', 'Medium', 'High'],
        datasets: [{
          label: 'Alerts Today',
          data: DB_ALERT_SEV,
          backgroundColor: ['#22c55e','#f97316','#ef4444'],
          borderRadius: 6,
          borderSkipped: false
        }]
      },
      options: {
        ...baseOpts,
        scales: {
          x: { ticks: { color: '#e5e7eb', font: { size: 11 } }, grid: { display: false } },
          y: { ticks: { color: '#9ca3af', font: { size: 10 } }, grid: { color: 'rgba(55,65,81,0.4)' }, beginAtZero: true }
        }
      }
    });
  }

  // ── 4. Time-filter buttons (Today / Week / Month)
  document.querySelectorAll('.filter-btn[data-period]').forEach(btn => {
    btn.addEventListener('click', async () => {
      document.querySelectorAll('.filter-btn[data-period]').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');

      const period = btn.getAttribute('data-period');
      try {
        const res  = await fetch(`../api/get_device_data.php?scope=trend&period=${period}`);
        const json = await res.json();
        if (json.status === 'ok' && weeklyChart) {
          weeklyChart.data.labels          = json.labels;
          weeklyChart.data.datasets[0].data = json.positive;
          weeklyChart.data.datasets[1].data = json.incidents;
          weeklyChart.update();
        }
      } catch (e) {
        console.warn('Trend fetch failed:', e);
      }
    });
  });

  // ── 5. Analytics section charts (lazy-init)
  let analyticsInit = false;
  function initAnalyticsCharts() {
    if (analyticsInit) return;
    analyticsInit = true;

    const awCtx = $('analyticsWeeklyChart');
    if (awCtx) {
      new Chart(awCtx, {
        type: 'bar',
        data: {
          labels: DB_TREND_LABELS,
          datasets: [
            {
              label: 'Positive %',
              data: DB_TREND_POS,
              backgroundColor: 'rgba(34,197,94,0.6)',
              borderRadius: 5
            },
            {
              label: 'Incidents',
              data: DB_TREND_INC,
              backgroundColor: 'rgba(249,115,22,0.6)',
              borderRadius: 5
            }
          ]
        },
        options: baseOpts
      });
    }

    const abCtx = $('analyticsBehaviorChart');
    if (abCtx) {
      new Chart(abCtx, {
        type: 'polarArea',
        data: {
          labels: ['Calm','Focused Play','Self-Regulation','Agitation','Aggressive'],
          datasets: [{
            data: DB_BEHAVIOR,
            backgroundColor: [
              'rgba(59,130,246,0.7)',
              'rgba(139,92,246,0.7)',
              'rgba(6,182,212,0.7)',
              'rgba(249,115,22,0.7)',
              'rgba(220,38,38,0.7)'
            ]
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { position: 'bottom', labels: { color: '#e5e7eb', font: { size: 11 } } }
          }
        }
      });
    }
  }

  // ── 6. Table search filter 
  window.filterTable = function (tbodyId, query, cols) {
    const q    = query.toLowerCase();
    const rows = document.querySelectorAll('#' + tbodyId + ' tr');
    rows.forEach(row => {
      const cells = row.querySelectorAll('td');
      const match = [...cells].some((td, i) => cols.includes(i) && td.textContent.toLowerCase().includes(q));
      row.style.display = match ? '' : 'none';
    });
  };

  //  Notification badge auto refresh (every 20s) 
  async function refreshBadge() {
    try {
      const res  = await fetch('../api/get_device_data.php?scope=alerts');
      const json = await res.json();
      if (json.status === 'ok') {
        const badge = document.querySelector('.notification-badge');
        if (badge) {
          badge.textContent   = json.unread > 99 ? '99+' : json.unread;
          badge.style.display = json.unread > 0 ? 'flex' : 'none';
        }
      }
    } catch (e) {
      // silently ignore if API not yet available
    }
  }
  refreshBadge();
  setInterval(refreshBadge, 20000);

  // Admin stat cards auto refresh (every 30 s) 
  async function refreshAdminStats() {
    try {
      const res  = await fetch('../api/get_dashboard_stats.php?period=day');
      const json = await res.json();
      if (json.status !== 'ok') return;
      const s = json.stats;

      // Update stat card values
      const setEl = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
      setEl('adminStatStudents', s.total_students);
      setEl('adminStatTeachers', typeof s.total_teachers !== 'undefined' ? s.total_teachers : document.getElementById('adminStatTeachers')?.textContent);
      setEl('adminStatDevices',  s.devices_online);
      setEl('adminStatAlerts',   s.total_alerts_today);

      // Update devices footer
      const devFooter = document.getElementById('adminStatDevicesFooter');
      if (devFooter && s.devices_total > 0) {
        const pct = Math.round(s.devices_online / s.devices_total * 100);
        devFooter.innerHTML = `<i data-lucide="signal-high"></i><span>${pct}% online</span>`;
      }

      // Update alerts footer
      const alertFooter = document.getElementById('adminStatAlertsFooter');
      if (alertFooter) {
        const trend = s.alert_trend === 'down' ? 'positive' : 'negative';
        const arrow = s.alert_trend === 'down' ? 'down' : 'up';
        alertFooter.className = `stat-footer ${trend}`;
        alertFooter.innerHTML = `<i data-lucide="arrow-${arrow}"></i><span>${s.alert_diff} vs yesterday</span>`;
      }
      if (window.lucide) lucide.createIcons();

      // Update last refreshed time
      const lastEl = document.getElementById('adminLastUpdated');
      if (lastEl) {
        const now = new Date();
        const t   = now.toTimeString().slice(0, 8);
        lastEl.textContent = t;
        lastEl.style.color = '#10b981';
        setTimeout(() => { lastEl.style.color = ''; }, 800);
      }
    } catch (e) {
      
    }
  }
  refreshAdminStats();
  setInterval(refreshAdminStats, 30000);

});