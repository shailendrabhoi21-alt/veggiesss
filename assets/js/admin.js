/**
 * Shantilal & Son's Admin Dashboard Helpers & Responsive Revenue Bar Charts
 */
document.addEventListener('DOMContentLoaded', () => {
  // Mobile Admin Sidebar Drawer
  const menuBtn = document.getElementById('adminMenuBtn');
  const closeBtn = document.getElementById('adminCloseBtn');
  const sidebar = document.getElementById('adminSidebar');
  const backdrop = document.getElementById('adminBackdrop');

  function setSidebarOpen(open) {
    if (!sidebar || !backdrop) return;
    sidebar.classList.toggle('open', open);
    backdrop.classList.toggle('open', open);
    if (menuBtn) menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.body.style.overflow = open ? 'hidden' : '';
  }

  if (menuBtn) menuBtn.addEventListener('click', () => setSidebarOpen(true));
  if (closeBtn) closeBtn.addEventListener('click', () => setSidebarOpen(false));
  if (backdrop) backdrop.addEventListener('click', () => setSidebarOpen(false));
  if (sidebar) {
    sidebar.querySelectorAll('a').forEach((lnk) => {
      lnk.addEventListener('click', () => {
        if (window.innerWidth <= 960) setSidebarOpen(false);
      });
    });
  }
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && sidebar && sidebar.classList.contains('open')) {
      setSidebarOpen(false);
    }
  });

  // Vegetable Image Preview
  const fileInput = document.querySelector('.js-img-input');
  if (fileInput) {
    fileInput.addEventListener('change', () => {
      const file = fileInput.files && fileInput.files[0];
      if (!file) return;
      const preview = document.querySelector('.js-img-preview');
      if (preview) {
        preview.src = URL.createObjectURL(file);
      }
    });
  }

  // Revenue Analytics Charts
  const monthlyEl = document.getElementById('monthlyRevenueChart');
  const yearlyEl = document.getElementById('yearlyRevenueChart');
  if (monthlyEl || yearlyEl) {
    const tooltip = document.createElement('div');
    tooltip.className = 'chart-tooltip';
    document.body.appendChild(tooltip);

    const drawAllCharts = () => {
      if (monthlyEl) {
        renderBarChart(monthlyEl, JSON.parse(monthlyEl.dataset.chart || '[]'), tooltip, {
          desktopWidth: 680,
          mobileWidth: 380,
          height: 270,
        });
      }
      if (yearlyEl) {
        renderBarChart(yearlyEl, JSON.parse(yearlyEl.dataset.chart || '[]'), tooltip, {
          desktopWidth: 460,
          mobileWidth: 360,
          height: 270,
        });
      }
    };

    drawAllCharts();
    let resizeTimer = null;
    window.addEventListener('resize', () => {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(drawAllCharts, 150);
    });
  }
});

function formatINRShort(value) {
  if (value >= 100000) return '₹' + (value / 100000).toFixed(1) + 'L';
  if (value >= 1000) return '₹' + (value / 1000).toFixed(1) + 'k';
  return '₹' + Math.round(value);
}

function formatINRFull(value) {
  return '₹' + Number(value || 0).toLocaleString('en-IN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
}

function renderBarChart(container, data, tooltip, dims) {
  if (!Array.isArray(data) || data.length === 0) {
    container.innerHTML = '<p style="color:var(--ad-muted); padding:2rem 0; text-align:center;">No Delivered revenue data yet.</p>';
    return;
  }

  const cw = container.clientWidth || dims.desktopWidth;
  const isCompact = cw < 460;
  const W = isCompact ? dims.mobileWidth : dims.desktopWidth;
  const H = isCompact ? 245 : dims.height;
  const pad = { top: 26, right: 12, bottom: isCompact ? 42 : 38, left: isCompact ? 48 : 56 };
  const plotW = W - pad.left - pad.right;
  const plotH = H - pad.top - pad.bottom;

  const rawMax = Math.max(...data.map((d) => Number(d.revenue || 0)), 0);
  const maxVal = rawMax > 0 ? rawMax * 1.15 : 100;
  const ticks = 4;

  const svgNS = 'http://www.w3.org/2000/svg';
  const svg = document.createElementNS(svgNS, 'svg');
  svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
  svg.setAttribute('role', 'img');

  for (let i = 0; i <= ticks; i++) {
    const ratio = i / ticks;
    const y = pad.top + plotH - ratio * plotH;
    const val = ratio * maxVal;

    const line = document.createElementNS(svgNS, 'line');
    line.setAttribute('x1', pad.left);
    line.setAttribute('x2', W - pad.right);
    line.setAttribute('y1', y);
    line.setAttribute('y2', y);
    line.setAttribute('stroke', i === 0 ? '#cbd5e1' : '#e2e8f0');
    if (i > 0) line.setAttribute('stroke-dasharray', '4 4');
    svg.appendChild(line);

    const lbl = document.createElementNS(svgNS, 'text');
    lbl.setAttribute('x', pad.left - 6);
    lbl.setAttribute('y', y + 4);
    lbl.setAttribute('text-anchor', 'end');
    lbl.setAttribute('font-size', isCompact ? '10' : '11');
    lbl.setAttribute('fill', '#64748b');
    lbl.textContent = formatINRShort(val);
    svg.appendChild(lbl);
  }

  const slotW = plotW / data.length;
  const barW = Math.min(44, Math.max(12, slotW * 0.56));

  data.forEach((item, idx) => {
    const rev = Number(item.revenue || 0);
    const cnt = Number(item.order_count || 0);
    const barH = rev > 0 ? Math.max(4, (rev / maxVal) * plotH) : 3;
    const x = pad.left + idx * slotW + (slotW - barW) / 2;
    const y = pad.top + plotH - barH;

    const rect = document.createElementNS(svgNS, 'rect');
    rect.setAttribute('x', x);
    rect.setAttribute('y', y);
    rect.setAttribute('width', barW);
    rect.setAttribute('height', barH);
    rect.setAttribute('rx', 5);
    rect.setAttribute('fill', rev <= 0 ? '#e2e8f0' : (item.highlight ? '#14532d' : '#16a34a'));
    rect.style.cursor = 'pointer';
    rect.style.transition = 'opacity 0.15s ease';

    const showTip = (clientX, clientY) => {
      tooltip.textContent = '';
      tooltip.appendChild(document.createTextNode(String(item.fullLabel) + ': '));
      const strong = document.createElement('strong');
      strong.textContent = formatINRFull(rev);
      tooltip.appendChild(strong);
      tooltip.appendChild(document.createTextNode(` (${cnt} Delivered)`));
      tooltip.style.opacity = '1';
      tooltip.style.left = Math.max(10, Math.min(window.innerWidth - 230, clientX - 80)) + 'px';
      tooltip.style.top = Math.max(12, clientY - 44) + 'px';
      rect.style.opacity = '0.85';
    };
    const hideTip = () => {
      tooltip.style.opacity = '0';
      rect.style.opacity = '1';
    };

    rect.addEventListener('mouseenter', (e) => showTip(e.clientX, e.clientY));
    rect.addEventListener('mousemove', (e) => showTip(e.clientX, e.clientY));
    rect.addEventListener('mouseleave', hideTip);
    rect.addEventListener('click', (e) => showTip(e.clientX, e.clientY));
    svg.appendChild(rect);

    if (rev > 0 && (!isCompact || data.length <= 6 || item.highlight)) {
      const valTxt = document.createElementNS(svgNS, 'text');
      valTxt.setAttribute('x', x + barW / 2);
      valTxt.setAttribute('y', y - 6);
      valTxt.setAttribute('text-anchor', 'middle');
      valTxt.setAttribute('font-size', isCompact ? '9' : '10');
      valTxt.setAttribute('font-weight', '700');
      valTxt.setAttribute('fill', '#14532d');
      valTxt.textContent = formatINRShort(rev);
      svg.appendChild(valTxt);
    }

    const xLbl = document.createElementNS(svgNS, 'text');
    xLbl.setAttribute('x', x + barW / 2);
    xLbl.setAttribute('y', H - 14);
    xLbl.setAttribute('text-anchor', 'middle');
    xLbl.setAttribute('font-size', isCompact && data.length >= 12 ? '9.5' : '11');
    xLbl.setAttribute('font-weight', item.highlight ? '800' : '600');
    xLbl.setAttribute('fill', item.highlight ? '#14532d' : '#475569');
    xLbl.textContent = item.label;
    svg.appendChild(xLbl);
  });

  container.innerHTML = '';
  container.appendChild(svg);
}
