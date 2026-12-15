class CWidgetGraphGrid extends CWidget {

	static VIZ_LINE = 0;
	static VIZ_SPARKLINE = 1;
	static VIZ_GAUGE = 2;
	static VIZ_VALUE = 3;
	static VIZ_STATUS = 4;
	static VIZ_BAR = 5;

	static LAYOUT_COLUMNS = 0;
	static LAYOUT_AUTO = 1;

	static SEVERITY_NAMES = ['N/A', 'Info', 'Warning', 'Average', 'High', 'Disaster'];

	onInitialize() {
		super.onInitialize();

		this._grid_root = null;
		this._cells = [];
		this._config = null;
		this._time_period = null;
		this._truncated = false;
		this._selected_hostid = null;
		this._selected_itemid = null;
	}

	promiseReady() {
		return super.promiseReady().then(() => {
			this._grid_root = this._body.querySelector('.graph-grid');
		});
	}

	getUpdateRequestData() {
		return {
			...super.getUpdateRequestData()
		};
	}

	setContents(response) {
		super.setContents(response);

		this._grid_root = this._body.querySelector('.graph-grid');

		if (response.error) {
			this._renderMessage(response.error, 'graph-grid-error');
			return;
		}

		this._cells = response.cells || [];
		this._config = response.config || {};
		this._time_period = response.time_period || null;
		this._truncated = !!response.truncated;

		if (!this._cells.length) {
			this._renderMessage(t('No hosts matched the filter.'), 'graph-grid-empty');
			return;
		}

		this._renderGrid();
	}

	onResize() {
		super.onResize();

		if (this._state === WIDGET_STATE_ACTIVE && this._cells.length && this._config) {
			this._applyLayout();
		}
	}

	_renderMessage(message, class_name) {
		if (!this._grid_root) {
			return;
		}

		this._grid_root.innerHTML = '';

		const node = document.createElement('div');
		node.className = class_name;
		node.textContent = message;
		this._grid_root.appendChild(node);
	}

	_renderGrid() {
		if (!this._grid_root) {
			return;
		}

		this._grid_root.innerHTML = '';

		const board = document.createElement('div');
		board.className = 'graph-grid-board';
		this._applyLayout(board);

		for (const cell of this._cells) {
			board.appendChild(this._createCell(cell));
		}

		this._grid_root.appendChild(board);

		if (this._truncated) {
			const note = document.createElement('div');
			note.className = 'graph-grid-truncated';
			note.textContent = `Showing first ${this._cells.length} hosts`;
			this._grid_root.appendChild(note);
		}
	}

	_applyLayout(board = null) {
		const target = board || this._grid_root?.querySelector('.graph-grid-board');

		if (!target || !this._config) {
			return;
		}

		if (this._config.layout_mode === CWidgetGraphGrid.LAYOUT_AUTO) {
			const min_width = Math.max(80, Number(this._config.min_cell_width) || 180);
			target.style.gridTemplateColumns = `repeat(auto-fill, minmax(${min_width}px, 1fr))`;
		}
		else {
			const columns = Math.max(1, Math.min(12, Number(this._config.columns) || 4));
			target.style.gridTemplateColumns = `repeat(${columns}, minmax(0, 1fr))`;
		}
	}

	_createCell(cell) {
		const viz = Number(this._config.visualization);
		const node = document.createElement('div');
		node.className = `graph-grid-cell graph-grid-cell-${this._vizName(viz)}`;
		node.tabIndex = 0;
		node.dataset.hostid = cell.hostid;
		node.dataset.itemid = cell.itemid;
		node.title = `${cell.hostname} — ${cell.item_name}`;

		const header = document.createElement('div');
		header.className = 'graph-grid-cell-header';

		if (this._config.show_hostname) {
			const host = document.createElement('div');
			host.className = 'graph-grid-host';
			host.textContent = cell.hostname;
			header.appendChild(host);
		}
		else {
			header.appendChild(document.createElement('div'));
		}

		if (this._config.show_problems && cell.problem_severity !== null && cell.problem_severity !== undefined) {
			const badge = document.createElement('span');
			const sev = Number(cell.problem_severity);
			badge.className = `graph-grid-badge graph-grid-badge-sev-${sev}`;
			badge.textContent = String(sev);
			badge.title = CWidgetGraphGrid.SEVERITY_NAMES[sev] || t('Problems');
			header.appendChild(badge);
		}

		node.appendChild(header);

		const body = document.createElement('div');
		body.className = 'graph-grid-body';
		body.appendChild(this._renderVisualization(viz, cell));
		node.appendChild(body);

		node.addEventListener('click', () => this._onCellActivate(cell));
		node.addEventListener('keydown', (e) => {
			if (e.key === 'Enter' || e.key === ' ') {
				e.preventDefault();
				this._onCellActivate(cell);
			}
		});

		return node;
	}

	_vizName(viz) {
		switch (viz) {
			case CWidgetGraphGrid.VIZ_LINE: return 'line';
			case CWidgetGraphGrid.VIZ_SPARKLINE: return 'sparkline';
			case CWidgetGraphGrid.VIZ_GAUGE: return 'gauge';
			case CWidgetGraphGrid.VIZ_VALUE: return 'value';
			case CWidgetGraphGrid.VIZ_STATUS: return 'status';
			case CWidgetGraphGrid.VIZ_BAR: return 'bar';
			default: return 'value';
		}
	}

	_renderVisualization(viz, cell) {
		switch (viz) {
			case CWidgetGraphGrid.VIZ_LINE:
				return this._renderLine(cell, false);
			case CWidgetGraphGrid.VIZ_SPARKLINE:
				return this._renderSparkline(cell);
			case CWidgetGraphGrid.VIZ_GAUGE:
				return this._renderGauge(cell);
			case CWidgetGraphGrid.VIZ_STATUS:
				return this._renderStatus(cell);
			case CWidgetGraphGrid.VIZ_BAR:
				return this._renderBar(cell);
			case CWidgetGraphGrid.VIZ_VALUE:
			default:
				return this._renderValue(cell);
		}
	}

	_formatValue(cell) {
		if (cell.value === null || cell.value === undefined || cell.value === '') {
			return t('No data');
		}

		const decimals = Number.isFinite(Number(this._config.decimals))
			? Number(this._config.decimals)
			: 2;

		if (cell.is_numeric) {
			const num = Number(cell.value);
			return Number.isFinite(num) ? num.toFixed(decimals) : String(cell.value);
		}

		return String(cell.value);
	}

	_valueColor(cell) {
		const thresholds = this._config.thresholds || [];
		let color = null;

		if (cell.is_numeric && cell.value !== null && cell.value !== undefined) {
			const value = Number(cell.value);

			for (const threshold of thresholds) {
				if (value >= Number(threshold.threshold)) {
					color = threshold.color;
				}
			}
		}

		return color ? `#${String(color).replace(/^#/, '')}` : null;
	}

	_themeStroke() {
		const dark = document.documentElement.getAttribute('theme') === 'dark-theme'
			|| document.body.classList.contains('theme-dark');

		return dark ? '#8aa0ad' : '#0275b8';
	}

	_renderValue(cell) {
		const wrap = document.createElement('div');
		const value = document.createElement('div');
		value.className = 'graph-grid-value';
		value.textContent = this._formatValue(cell);

		const color = this._valueColor(cell);
		if (color) {
			value.style.color = color;
		}

		if (cell.units && cell.value !== null && cell.value !== undefined) {
			const units = document.createElement('span');
			units.className = 'graph-grid-units';
			units.textContent = cell.units;
			value.appendChild(units);
		}

		wrap.appendChild(value);

		const item = document.createElement('div');
		item.className = 'graph-grid-item-name';
		item.textContent = cell.item_name;
		wrap.appendChild(item);

		return wrap;
	}

	_renderSparkline(cell) {
		const row = document.createElement('div');
		row.className = 'graph-grid-sparkline-row';
		row.appendChild(this._renderLine(cell, true));

		const value = document.createElement('div');
		value.className = 'graph-grid-value';
		value.textContent = this._formatValue(cell);

		const color = this._valueColor(cell);
		if (color) {
			value.style.color = color;
		}

		row.appendChild(value);
		return row;
	}

	_renderLine(cell, compact) {
		const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		svg.classList.add('graph-grid-svg');
		svg.setAttribute('viewBox', compact ? '0 0 120 36' : '0 0 200 80');
		svg.setAttribute('preserveAspectRatio', 'none');
		svg.setAttribute('role', 'img');
		svg.setAttribute('aria-label', cell.item_name);

		const series = Array.isArray(cell.series) ? cell.series : [];

		if (series.length < 2) {
			const text = document.createElementNS('http://www.w3.org/2000/svg', 'text');
			text.setAttribute('x', '50%');
			text.setAttribute('y', '50%');
			text.setAttribute('text-anchor', 'middle');
			text.setAttribute('dominant-baseline', 'middle');
			text.setAttribute('fill', this._themeStroke());
			text.setAttribute('font-size', compact ? '10' : '12');
			text.textContent = t('No data');
			svg.appendChild(text);
			return svg;
		}

		const width = compact ? 120 : 200;
		const height = compact ? 36 : 80;
		const pad = compact ? 2 : 6;
		const values = series.map((p) => Number(p.value));
		let min = Math.min(...values);
		let max = Math.max(...values);

		if (min === max) {
			min -= 1;
			max += 1;
		}

		const points = series.map((point, index) => {
			const x = pad + (index / (series.length - 1)) * (width - pad * 2);
			const y = height - pad - ((Number(point.value) - min) / (max - min)) * (height - pad * 2);
			return `${x},${y}`;
		}).join(' ');

		const color = this._valueColor(cell) || this._themeStroke();
		const polyline = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
		polyline.setAttribute('fill', 'none');
		polyline.setAttribute('stroke', color);
		polyline.setAttribute('stroke-width', compact ? '1.5' : '2');
		polyline.setAttribute('stroke-linejoin', 'round');
		polyline.setAttribute('stroke-linecap', 'round');
		polyline.setAttribute('points', points);
		svg.appendChild(polyline);

		if (!compact) {
			const area = document.createElementNS('http://www.w3.org/2000/svg', 'polygon');
			const first = points.split(' ')[0];
			const last = points.split(' ').slice(-1)[0];
			area.setAttribute('points', `${first.split(',')[0]},${height - pad} ${points} ${last.split(',')[0]},${height - pad}`);
			area.setAttribute('fill', color);
			area.setAttribute('opacity', '0.12');
			svg.insertBefore(area, polyline);
		}

		return svg;
	}

	_renderGauge(cell) {
		const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		svg.classList.add('graph-grid-svg');
		svg.setAttribute('viewBox', '0 0 120 78');
		svg.setAttribute('role', 'img');

		const min = Number(this._config.value_min);
		const max = Number(this._config.value_max);
		const value = cell.is_numeric && cell.value !== null ? Number(cell.value) : null;
		const ratio = value === null || max === min
			? 0
			: Math.max(0, Math.min(1, (value - min) / (max - min)));

		const cx = 60;
		const cy = 58;
		const r = 42;
		const start = Math.PI;
		const end = 0;
		const angle = start + (end - start) * ratio;

		const arc = (from, to, stroke, width = 8) => {
			const x1 = cx + r * Math.cos(from);
			const y1 = cy + r * Math.sin(from);
			const x2 = cx + r * Math.cos(to);
			const y2 = cy + r * Math.sin(to);
			const large = (from - to) > Math.PI ? 1 : 0;
			const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
			path.setAttribute('d', `M ${x1} ${y1} A ${r} ${r} 0 ${large} 1 ${x2} ${y2}`);
			path.setAttribute('fill', 'none');
			path.setAttribute('stroke', stroke);
			path.setAttribute('stroke-width', String(width));
			path.setAttribute('stroke-linecap', 'round');
			svg.appendChild(path);
		};

		arc(Math.PI, 0, 'rgba(128,128,128,0.25)', 8);

		const color = this._valueColor(cell) || this._themeStroke();
		if (ratio > 0) {
			arc(Math.PI, angle, color, 8);
		}

		const needle_x = cx + (r - 6) * Math.cos(angle);
		const needle_y = cy + (r - 6) * Math.sin(angle);
		const needle = document.createElementNS('http://www.w3.org/2000/svg', 'line');
		needle.setAttribute('x1', String(cx));
		needle.setAttribute('y1', String(cy));
		needle.setAttribute('x2', String(needle_x));
		needle.setAttribute('y2', String(needle_y));
		needle.setAttribute('stroke', color);
		needle.setAttribute('stroke-width', '2');
		svg.appendChild(needle);

		const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
		label.setAttribute('x', '60');
		label.setAttribute('y', '28');
		label.setAttribute('text-anchor', 'middle');
		label.setAttribute('fill', color);
		label.setAttribute('font-size', '11');
		label.setAttribute('font-weight', '700');
		label.textContent = this._formatValue(cell) + (cell.units ? ` ${cell.units}` : '');
		svg.appendChild(label);

		return svg;
	}

	_renderBar(cell) {
		const wrap = document.createElement('div');
		const value = document.createElement('div');
		value.className = 'graph-grid-value';
		value.style.fontSize = '16px';
		value.textContent = this._formatValue(cell);

		if (cell.units && cell.value !== null && cell.value !== undefined) {
			const units = document.createElement('span');
			units.className = 'graph-grid-units';
			units.textContent = cell.units;
			value.appendChild(units);
		}

		wrap.appendChild(value);

		const track = document.createElement('div');
		track.className = 'graph-grid-bar-track';

		const fill = document.createElement('div');
		fill.className = 'graph-grid-bar-fill';

		const min = Number(this._config.value_min);
		const max = Number(this._config.value_max);
		const numeric = cell.is_numeric && cell.value !== null ? Number(cell.value) : null;
		const ratio = numeric === null || max === min
			? 0
			: Math.max(0, Math.min(1, (numeric - min) / (max - min)));

		fill.style.width = `${ratio * 100}%`;
		fill.style.background = this._valueColor(cell) || this._themeStroke();
		track.appendChild(fill);
		wrap.appendChild(track);

		return wrap;
	}

	_renderStatus(cell) {
		const tile = document.createElement('div');
		tile.className = 'graph-grid-status';

		const color = this._valueColor(cell) || this._themeStroke();
		tile.style.background = color;
		tile.style.color = this._contrastText(color);

		const value = document.createElement('div');
		value.className = 'graph-grid-value';
		value.textContent = this._formatValue(cell);

		if (cell.units && cell.value !== null && cell.value !== undefined && cell.value !== t('No data')) {
			const units = document.createElement('span');
			units.className = 'graph-grid-units';
			units.style.color = 'inherit';
			units.style.opacity = '0.85';
			units.textContent = cell.units;
			value.appendChild(units);
		}

		tile.appendChild(value);
		return tile;
	}

	_contrastText(bg) {
		const hex = String(bg).replace('#', '');
		if (hex.length !== 6) {
			return '#fff';
		}

		const r = parseInt(hex.slice(0, 2), 16);
		const g = parseInt(hex.slice(2, 4), 16);
		const b = parseInt(hex.slice(4, 6), 16);
		const luma = (0.299 * r + 0.587 * g + 0.114 * b) / 255;

		return luma > 0.6 ? '#1f2c33' : '#ffffff';
	}

	_onCellActivate(cell) {
		this._selected_hostid = cell.hostid;
		this._selected_itemid = cell.itemid;

		this.broadcast({
			[CWidgetsData.DATA_TYPE_HOST_ID]: [cell.hostid],
			[CWidgetsData.DATA_TYPE_HOST_IDS]: [cell.hostid],
			[CWidgetsData.DATA_TYPE_ITEM_ID]: [cell.itemid],
			[CWidgetsData.DATA_TYPE_ITEM_IDS]: [cell.itemid]
		});

		const action = Number(this._config.click_action);
		let url = cell.urls?.graph;

		if (action === 1) {
			url = cell.urls?.latest;
		}
		else if (action === 2) {
			url = cell.urls?.host;
		}

		if (url) {
			window.open(url, '_blank');
		}
	}
}
