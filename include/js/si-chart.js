/**
 * Charts for reports and the dashboard, drawn with Chart.js.
 *
 * siChart('element-id', {
 *   type:    'bar', 'hbar' (horizontal), 'area' or 'donut',
 *   labels:  ['Jan', 'Feb'],
 *   series:  [{ name: 'Sales', data: [1, 2], color: 'success', format: fn }],   color and format are optional
 *   height:  240,
 *   stacked: true,                 bars on top of each other
 *   spark:   true,                 no axes, legend or grid
 *   format:  function (value) {},  how to write a value
 *   colors:  ['good', 'critical'], one for each slice of a donut
 *   total:   'Total'               text in the middle of a donut
 * });
 *
 * Returns { update(newSpec) }. Colours follow the light or dark theme.
 */
(function () {
	'use strict';

	// [light, dark]. The order keeps neighbours apart for people who are colour blind, so do not shuffle it.
	var SERIES = [
		['#257de0', '#338ced'], ['#f47230', '#e76624'], ['#00b894', '#00a888'], ['#f2a600', '#d28e05'],
		['#ee7fac', '#e24d8b'], ['#008a17', '#0aac23'], ['#6a4ce2', '#9887ef'], ['#ec4647', '#eb6263']
	];
	var NAMED = {
		primary: SERIES[0], success: ['#2fb344', '#2fb344'], danger: ['#dc3c3d', '#dc3c3d'],
		good: ['#0aac23', '#0aac23'], warning: ['#fbb315', '#fbb315'], serious: ['#f18a59', '#f18a59'],
		critical: ['#dc3c3d', '#dc3c3d'], worst: ['#8f1d1e', '#a52a2b'], other: ['#9c9c9c', '#747474']
	};

	function isDark() { return document.documentElement.getAttribute('data-bs-theme') === 'dark'; }

	/** The theme's colours are light-dark() expressions, which a canvas cannot read, so let an element work them out. */
	function cssColor(name) {
		var probe = document.createElement('span');
		probe.style.cssText = 'display:none;color:var(' + name + ')';
		document.body.appendChild(probe);
		var value = getComputedStyle(probe).color;
		probe.remove();
		return value;
	}

	function color(wanted, index) {
		var pair = NAMED[wanted] || SERIES[index] || NAMED.other;
		return pair[isDark() ? 1 : 0];
	}

	function sum(list) { return list.reduce(function (a, b) { return a + (Number(b) || 0); }, 0); }

	/** More than eight colours cannot be told apart, so the smallest become one "Other". */
	function foldSeries(series) {
		if (series.length <= SERIES.length) return series;
		var keep = series.slice().sort(function (a, b) { return sum(b.data) - sum(a.data); }).slice(0, SERIES.length - 1);
		var rest = series.filter(function (s) { return keep.indexOf(s) < 0; });
		return series.filter(function (s) { return keep.indexOf(s) >= 0; }).concat({
			name: window.SI_CHART_OTHER || 'Other', color: 'other',
			data: rest[0].data.map(function (_, i) { return sum(rest.map(function (s) { return s.data[i]; })); })
		});
	}

	function foldSlices(labels, data) {
		if (labels.length <= SERIES.length) return { labels: labels, data: data, folded: false };
		var n = SERIES.length - 1;
		return { labels: labels.slice(0, n).concat(window.SI_CHART_OTHER || 'Other'), data: data.slice(0, n).concat(sum(data.slice(n))), folded: true };
	}

	function shorten(text) {
		text = String(text);
		return text.length > 24 ? text.slice(0, 23) + '…' : text;
	}

	function config(spec) {
		var surface = cssColor('--tblr-bg-surface');
		var ink     = cssColor('--tblr-body-color');
		var line    = cssColor('--tblr-border-color');
		var donut   = spec.type === 'donut';
		var area    = spec.type === 'area';
		var sideways = spec.type === 'hbar';
		var write   = spec.format || function (v) { return Number(v).toLocaleString(); };
		var labels  = spec.labels;
		var series  = spec.stacked ? foldSeries(spec.series) : spec.series;
		var total   = 0;
		var datasets;

		if (donut) {
			var slices = foldSlices(labels, series[0].data);
			labels = slices.labels;
			total  = sum(slices.data);
			datasets = [{
				label: series[0].name, data: slices.data, borderWidth: 2, borderColor: surface, hoverBorderColor: surface,
				backgroundColor: labels.map(function (_, i) {
					return color(slices.folded && i === labels.length - 1 ? 'other' : (spec.colors || [])[i], i);
				})
			}];
		} else {
			datasets = series.map(function (s, i) {
				var c = color(s.color, i);
				return area ? {
					label: s.name, data: s.data, borderColor: c, backgroundColor: c + '1a', pointBackgroundColor: c, pointBorderColor: surface,
					fill: true, borderWidth: 2, cubicInterpolationMode: 'monotone', pointRadius: 0, pointHoverRadius: 5, pointBorderWidth: 2, pointHitRadius: 12
				} : {
					label: s.name, data: s.data, backgroundColor: c, maxBarThickness: 24, borderRadius: spec.stacked || spec.spark ? 0 : 4,
					borderColor: surface, borderWidth: spec.stacked ? (sideways ? { right: 2 } : { top: 2 }) : 0, borderSkipped: spec.stacked ? false : 'start'
				};
			});
		}

		function valueOf(item) {
			var s = series[item.datasetIndex] || {};
			return (s.format || write)(donut ? item.parsed : item.parsed[sideways ? 'x' : 'y']);
		}

		var valueAxis = {
			stacked: !!spec.stacked, beginAtZero: true, display: !spec.spark, border: { display: false }, grid: { color: line, drawTicks: false },
			ticks: { color: ink, padding: 8, maxTicksLimit: 6, callback: function (v) { return ((series[0] || {}).format || write)(v); } }
		};
		var nameAxis = {
			stacked: !!spec.stacked, display: !spec.spark, grid: { display: false }, border: { color: line },
			ticks: { color: ink, autoSkip: !sideways, maxRotation: 35, callback: function (v) { return shorten(this.getLabelForValue(v)); } }
		};

		return {
			type: donut ? 'doughnut' : (area ? 'line' : 'bar'),
			data: { labels: labels, datasets: datasets },
			options: {
				responsive: true, maintainAspectRatio: false, animation: false,
				indexAxis: sideways ? 'y' : 'x',
				cutout: donut ? '64%' : undefined,
				interaction: donut ? { mode: 'nearest', intersect: true } : { mode: 'index', axis: sideways ? 'y' : 'x', intersect: false },
				font: { family: 'inherit' },
				scales: donut ? {} : (sideways ? { x: valueAxis, y: nameAxis } : { x: nameAxis, y: valueAxis }),
				plugins: {
					legend: {
						display: !spec.spark && (donut || series.length > 1), position: 'bottom',
						labels: {
							color: ink, usePointStyle: true, pointStyle: 'circle', boxHeight: 7,
							generateLabels: function (chart) {
								var base = (donut ? Chart.overrides.doughnut : Chart.defaults).plugins.legend.labels.generateLabels(chart);
								return base.map(function (item, i) {
									item.fontColor = ink;
									if (donut) {
										item.text = shorten(labels[i]) + ' (' + (total ? (datasets[0].data[i] / total * 100).toFixed(1) : '0.0') + '%)';
									} else {
										item.text = shorten(item.text);
										item.fillStyle = color(series[i].color, i);
									}
									item.lineWidth = 0;
									return item;
								});
							}
						}
					},
					tooltip: {
						usePointStyle: true, boxPadding: 4, filter: spec.stacked ? function (item) { return item.raw !== 0; } : undefined,
						callbacks: {
							title: function (items) { return spec.spark || !items.length ? '' : String(labels[items[0].dataIndex]); },
							label: function (item) { return ' ' + (donut ? '' : item.dataset.label + ': ') + valueOf(item); },
							labelColor: function (item) {
								var c = donut ? datasets[0].backgroundColor[item.dataIndex] : color(series[item.datasetIndex].color, item.datasetIndex);
								return { backgroundColor: c, borderColor: c };
							}
						}
					}
				}
			},
			plugins: donut && spec.total ? [{
				id: 'siTotal',
				afterDatasetsDraw: function (chart) {
					var arc = chart.getDatasetMeta(0).data[0];
					if (!arc) return;
					var ctx = chart.ctx, font = getComputedStyle(chart.canvas).fontFamily;
					ctx.save();
					ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillStyle = ink;
					ctx.font = '12px ' + font; ctx.fillText(spec.total, arc.x, arc.y - 11);
					ctx.font = '600 16px ' + font; ctx.fillText(write(total), arc.x, arc.y + 9);
					ctx.restore();
				}
			}] : []
		};
	}

	window.siChart = function (id, spec) {
		var box = document.getElementById(id);
		if (!box) return null;
		var canvas = document.createElement('canvas');
		canvas.setAttribute('role', 'img');
		canvas.setAttribute('aria-label', spec.series.map(function (s) { return s.name; }).join(', '));
		box.style.position = 'relative';
		box.style.height = (spec.height || 240) + 'px';
		box.appendChild(canvas);

		var chart = null;
		function draw() {
			if (chart) chart.destroy();
			Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
			chart = new Chart(canvas, config(spec));
		}
		draw();
		document.documentElement.addEventListener('si-theme-changed', draw);
		return { update: function (next) { spec = next; draw(); } };
	};
})();
