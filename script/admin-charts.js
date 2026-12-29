(() => {
  const SVG_NS = 'http://www.w3.org/2000/svg';

  function el(tag, attrs = {}) {
    const node = document.createElementNS(SVG_NS, tag);
    for (const [key, value] of Object.entries(attrs)) {
      node.setAttribute(key, String(value));
    }
    return node;
  }

  function formatCompactKes(value) {
    const n = Number(value || 0);
    if (n >= 1_000_000) return `${trimZero((n / 1_000_000).toFixed(1))}M`;
    if (n >= 1_000) return `${trimZero((n / 1_000).toFixed(1))}K`;
    if (Number.isInteger(n)) return String(n);
    return n.toFixed(n < 10 ? 1 : 0);
  }

  function formatKes(value) {
    return `KES ${Number(value || 0).toLocaleString('en-KE', {
      minimumFractionDigits: Number(value || 0) % 1 === 0 ? 0 : 2,
      maximumFractionDigits: 2,
    })}`;
  }

  function trimZero(text) {
    return text.replace(/\.0$/, '');
  }

  function niceMax(rawMax, steps = 4) {
    const max = Math.max(0, Number(rawMax || 0));
    if (max <= 0) return steps;
    const roughStep = max / steps;
    const magnitude = Math.pow(10, Math.floor(Math.log10(roughStep)));
    const normalized = roughStep / magnitude;
    let niceStep;
    if (normalized <= 1) niceStep = 1;
    else if (normalized <= 2) niceStep = 2;
    else if (normalized <= 2.5) niceStep = 2.5;
    else if (normalized <= 5) niceStep = 5;
    else niceStep = 10;
    return Math.ceil(max / (niceStep * magnitude)) * (niceStep * magnitude);
  }

  function buildSmoothPath(points) {
    if (!points.length) return '';
    if (points.length === 1) return `M ${points[0].x} ${points[0].y}`;
    return points.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(2)} ${p.y.toFixed(2)}`).join(' ');
  }

  function renderAreaChart(container, config) {
    if (!container) return;
    const labels = config.labels || [];
    const primary = (config.primary || []).map(v => Number(v || 0));
    const secondary = config.secondary ? config.secondary.map(v => Number(v || 0)) : null;
    const tickets = config.tickets ? config.tickets.map(v => Number(v || 0)) : null;
    const notes = config.notes || [];
    const primaryLabel = config.primaryLabel || 'Revenue';
    const secondaryLabel = config.secondaryLabel || 'Previous period';
    const tooltipTitle = config.tooltipTitle || 'Total Revenue';

    container.replaceChildren();
    container.classList.add('ha-chart-host');

    const width = Math.max(360, container.clientWidth || 720);
    const height = Number(config.height || 240);
    const pad = { top: 18, right: 18, bottom: 32, left: 52 };
    const plotW = Math.max(100, width - pad.left - pad.right);
    const plotH = Math.max(80, height - pad.top - pad.bottom);

    const rawMax = Math.max(
      ...primary,
      ...(secondary || [0]),
      0,
    );
    const yMax = niceMax(rawMax, 4);
    const gradId = `haAreaGrad_${Math.random().toString(36).slice(2, 9)}`;

    const svg = el('svg', {
      viewBox: `0 0 ${width} ${height}`,
      class: 'ha-area-svg',
      role: 'img',
      'aria-label': config.ariaLabel || 'Historical revenue area chart',
    });

    const defs = el('defs');
    const grad = el('linearGradient', { id: gradId, x1: '0', y1: '0', x2: '0', y2: '1' });
    grad.append(
      el('stop', { offset: '0%', 'stop-color': '#a91f2a', 'stop-opacity': '0.26' }),
      el('stop', { offset: '75%', 'stop-color': '#a91f2a', 'stop-opacity': '0.06' }),
      el('stop', { offset: '100%', 'stop-color': '#a91f2a', 'stop-opacity': '0' }),
    );
    defs.append(grad);
    svg.append(defs);

    // Horizontal gridlines & Y-axis labels
    const ticks = 4;
    for (let i = 0; i <= ticks; i++) {
      const value = (yMax / ticks) * (ticks - i);
      const y = pad.top + (plotH * i) / ticks;
      svg.append(el('line', {
        x1: pad.left,
        x2: width - pad.right,
        y1: y,
        y2: y,
        stroke: i === ticks ? '#dfe3e8' : '#eff1f4',
        'stroke-width': 1,
      }));
      const text = el('text', {
        x: pad.left - 10,
        y: y + 3.5,
        'text-anchor': 'end',
        class: 'ha-axis-label',
      });
      text.textContent = formatCompactKes(value);
      svg.append(text);
    }

    const stepX = labels.length > 1 ? plotW / (labels.length - 1) : 0;
    const xAt = i => labels.length > 1 ? pad.left + stepX * i : pad.left + plotW / 2;
    const yAt = v => pad.top + plotH - (yMax > 0 ? (v / yMax) * plotH : 0);

    const primaryPoints = primary.map((v, i) => ({ x: xAt(i), y: yAt(v), v }));
    const secondaryPoints = secondary ? secondary.map((v, i) => ({ x: xAt(i), y: yAt(v), v })) : null;

    // X-axis labels (avoid crowding)
    const labelEvery = labels.length > 14 ? Math.ceil(labels.length / 8) : (labels.length > 10 ? 1 : 1);
    labels.forEach((label, i) => {
      if (i % labelEvery !== 0 && i !== labels.length - 1) return;
      const text = el('text', {
        x: xAt(i),
        y: height - 10,
        'text-anchor': i === 0 && labels.length > 1 ? 'start' : (i === labels.length - 1 && labels.length > 1 ? 'end' : 'middle'),
        class: 'ha-axis-label',
      });
      text.textContent = label;
      svg.append(text);
    });

    // Secondary comparison line (subtle gray like the screenshot)
    if (secondaryPoints && secondaryPoints.some(p => p.v > 0)) {
      svg.append(el('path', {
        d: buildSmoothPath(secondaryPoints),
        fill: 'none',
        stroke: '#e1e4e8',
        'stroke-width': 1.6,
        'stroke-linejoin': 'round',
        'stroke-linecap': 'round',
      }));
    }

    // Primary area fill
    if (primaryPoints.length >= 2) {
      const areaD = `${buildSmoothPath(primaryPoints)} L ${primaryPoints[primaryPoints.length - 1].x.toFixed(2)} ${(pad.top + plotH).toFixed(2)} L ${primaryPoints[0].x.toFixed(2)} ${(pad.top + plotH).toFixed(2)} Z`;
      svg.append(el('path', { d: areaD, fill: `url(#${gradId})` }));
      svg.append(el('path', {
        d: buildSmoothPath(primaryPoints),
        fill: 'none',
        stroke: '#a91f2a',
        'stroke-width': 2.1,
        'stroke-linejoin': 'round',
        'stroke-linecap': 'round',
      }));
    } else if (primaryPoints.length === 1) {
      svg.append(el('circle', {
        cx: primaryPoints[0].x,
        cy: primaryPoints[0].y,
        r: 5,
        fill: '#a91f2a',
      }));
    }

    // Crosshair + focus dots
    const crosshair = el('line', {
      x1: 0, x2: 0, y1: pad.top, y2: pad.top + plotH,
      stroke: '#cfd4dc',
      'stroke-width': 1,
      'stroke-dasharray': '3 3',
      opacity: 0,
    });
    const secDot = el('circle', { r: 4, fill: '#d6dae0', stroke: '#fff', 'stroke-width': 1.5, opacity: 0 });
    const priDot = el('circle', { r: 5, fill: '#a91f2a', stroke: '#fff', 'stroke-width': 2, opacity: 0 });
    svg.append(crosshair, secDot, priDot);

    const tooltip = document.createElement('div');
    tooltip.className = 'ha-chart-tooltip';
    tooltip.hidden = true;

    function showAt(index) {
      if (index < 0 || index >= labels.length) return;
      const p = primaryPoints[index];
      crosshair.setAttribute('x1', p.x);
      crosshair.setAttribute('x2', p.x);
      crosshair.setAttribute('opacity', '1');
      priDot.setAttribute('cx', p.x);
      priDot.setAttribute('cy', p.y);
      priDot.setAttribute('opacity', '1');

      let secHtml = '';
      if (secondaryPoints) {
        const s = secondaryPoints[index];
        secDot.setAttribute('cx', s.x);
        secDot.setAttribute('cy', s.y);
        secDot.setAttribute('opacity', '1');
        secHtml = `<div class="ha-tt-row"><span>${escapeHtml(secondaryLabel)}</span><b class="ha-tt-muted">${escapeHtml(formatKes(s.v))}</b></div>`;
      }
      const ticketHtml = tickets
        ? `<div class="ha-tt-row"><span>Tickets sold</span><b>${Number(tickets[index] || 0)}</b></div>`
        : '';
      const noteText = notes[index] ? `<div class="ha-tt-note">${escapeHtml(notes[index])}</div>` : '';

      tooltip.innerHTML = `<div class="ha-tt-title">${escapeHtml(tooltipTitle)}</div><div class="ha-tt-row"><span>${escapeHtml(labels[index])}</span><b class="ha-tt-accent">${escapeHtml(formatKes(p.v))}</b></div>${secHtml}${ticketHtml}${noteText}`;
      tooltip.hidden = false;

      const xPct = (p.x / width) * 100;
      tooltip.style.top = `${Math.max(8, Math.min(height - 96, p.y - 36))}px`;
      if (xPct > 62) {
        tooltip.style.left = '';
        tooltip.style.right = `${Math.max(8, width - p.x + 14)}px`;
      } else {
        tooltip.style.right = '';
        tooltip.style.left = `${Math.min(width - 180, p.x + 14)}px`;
      }
    }

    function hideTooltip() {
      crosshair.setAttribute('opacity', '0');
      priDot.setAttribute('opacity', '0');
      secDot.setAttribute('opacity', '0');
      tooltip.hidden = true;
    }

    // Interactive overlay rect
    const overlay = el('rect', {
      x: pad.left - 8,
      y: pad.top,
      width: plotW + 16,
      height: plotH,
      fill: 'transparent',
      style: 'cursor:crosshair',
    });
    overlay.addEventListener('pointermove', event => {
      const rect = svg.getBoundingClientRect();
      const relX = ((event.clientX - rect.left) / rect.width) * width;
      if (labels.length <= 1) {
        showAt(0);
        return;
      }
      const idx = Math.max(0, Math.min(labels.length - 1, Math.round((relX - pad.left) / stepX)));
      showAt(idx);
    });
    overlay.addEventListener('pointerleave', hideTooltip);
    svg.append(overlay);

    container.append(svg, tooltip);
  }

  function renderBarChart(container, config) {
    if (!container) return;
    const labels = config.labels || [];
    const values = (config.values || []).map(v => Number(v || 0));
    const capacities = config.capacities ? config.capacities.map(v => Number(v || 0)) : null;
    const revenues = config.revenues ? config.revenues.map(v => Number(v || 0)) : null;
    const unitLabel = config.unitLabel || 'tickets';

    container.replaceChildren();
    container.classList.add('ha-chart-host');

    const width = Math.max(320, container.clientWidth || 560);
    const height = Number(config.height || 230);
    const pad = { top: 18, right: 16, bottom: 38, left: 38 };
    const plotW = Math.max(100, width - pad.left - pad.right);
    const plotH = Math.max(80, height - pad.top - pad.bottom);

    const rawMax = Math.max(...values, ...(capacities || [0]), 1);
    const yMax = Math.max(4, niceMax(rawMax, 4));
    const barGradId = `haBarGrad_${Math.random().toString(36).slice(2, 9)}`;

    const svg = el('svg', {
      viewBox: `0 0 ${width} ${height}`,
      class: 'ha-bar-svg',
      role: 'img',
      'aria-label': config.ariaLabel || 'Tickets bought bar chart',
    });

    const defs = el('defs');
    const grad = el('linearGradient', { id: barGradId, x1: '0', y1: '0', x2: '0', y2: '1' });
    grad.append(
      el('stop', { offset: '0%', 'stop-color': '#cc3b46' }),
      el('stop', { offset: '100%', 'stop-color': '#9f1d27' }),
    );
    defs.append(grad);
    svg.append(defs);

    const ticks = 4;
    for (let i = 0; i <= ticks; i++) {
      const value = (yMax / ticks) * (ticks - i);
      const y = pad.top + (plotH * i) / ticks;
      svg.append(el('line', {
        x1: pad.left,
        x2: width - pad.right,
        y1: y,
        y2: y,
        stroke: i === ticks ? '#dfe3e8' : '#eff1f4',
        'stroke-width': 1,
      }));
      const text = el('text', {
        x: pad.left - 8,
        y: y + 3.5,
        'text-anchor': 'end',
        class: 'ha-axis-label',
      });
      text.textContent = Number.isInteger(value) ? String(value) : value.toFixed(1);
      svg.append(text);
    }

    const tooltip = document.createElement('div');
    tooltip.className = 'ha-chart-tooltip';
    tooltip.hidden = true;

    const count = Math.max(1, labels.length);
    const slotW = plotW / count;
    const barW = Math.max(10, Math.min(36, slotW * 0.56));

    labels.forEach((label, i) => {
      const cx = pad.left + slotW * i + slotW / 2;
      const x = cx - barW / 2;
      const v = values[i];
      const barH = yMax > 0 ? Math.max(v > 0 ? 4 : 0, (v / yMax) * plotH) : 0;
      const y = pad.top + plotH - barH;

      // Background track (full capacity or full height guide)
      const capH = capacities && capacities[i] > 0 ? (capacities[i] / yMax) * plotH : plotH;
      svg.append(el('rect', {
        x,
        y: pad.top + plotH - capH,
        width: barW,
        height: capH,
        rx: 4,
        fill: '#f3f5f7',
      }));

      if (barH > 0) {
        svg.append(el('rect', {
          x,
          y,
          width: barW,
          height: barH,
          rx: 4,
          fill: `url(#${barGradId})`,
        }));
      }

      if (v > 0 && slotW >= 34) {
        const valText = el('text', {
          x: cx,
          y: Math.max(pad.top + 8, y - 5),
          'text-anchor': 'middle',
          class: 'ha-bar-value',
        });
        valText.textContent = String(v);
        svg.append(valText);
      }

      const xText = el('text', {
        x: cx,
        y: height - 13,
        'text-anchor': 'middle',
        class: 'ha-axis-label',
      });
      const shortLabel = String(label).length > 12 ? `${String(label).slice(0, 11)}…` : String(label);
      xText.textContent = shortLabel;
      svg.append(xText);

      const hit = el('rect', {
        x: pad.left + slotW * i,
        y: pad.top,
        width: slotW,
        height: plotH,
        fill: 'transparent',
        style: 'cursor:pointer',
      });
      hit.addEventListener('pointerenter', () => {
        const capHtml = capacities
          ? `<div class="ha-tt-row"><span>Capacity</span><b>${capacities[i]}</b></div><div class="ha-tt-row"><span>Remaining</span><b>${Math.max(0, capacities[i] - v)}</b></div>`
          : '';
        const revHtml = revenues
          ? `<div class="ha-tt-row"><span>Revenue</span><b class="ha-tt-accent">${escapeHtml(formatKes(revenues[i]))}</b></div>`
          : '';
        tooltip.innerHTML = `<div class="ha-tt-title">${escapeHtml(label)}</div><div class="ha-tt-row"><span>Sold</span><b>${v} ${escapeHtml(unitLabel)}</b></div>${capHtml}${revHtml}`;
        tooltip.hidden = false;
        const xPct = (cx / width) * 100;
        tooltip.style.top = `${Math.max(8, y - 34)}px`;
        if (xPct > 62) {
          tooltip.style.left = '';
          tooltip.style.right = `${Math.max(8, width - cx + barW / 2 + 8)}px`;
        } else {
          tooltip.style.right = '';
          tooltip.style.left = `${Math.min(width - 170, cx + barW / 2 + 8)}px`;
        }
      });
      hit.addEventListener('pointerleave', () => { tooltip.hidden = true; });
      svg.append(hit);
    });

    container.append(svg, tooltip);
  }

  function escapeHtml(text) {
    return String(text ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  window.HarkCharts = { renderAreaChart, renderBarChart };
})();
