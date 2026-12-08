/* SILONG – draws the dashboard charts from JSON stored in data-chart attributes. */
(function () {
  'use strict';
  if (typeof Chart === 'undefined') { return; }
  var palette = ['#2563EB', '#F59E0B', '#16A34A', '#DC2626', '#172554', '#64748B'];
  var peso = function (v) { return '₱' + Number(v).toLocaleString('en-PH', { minimumFractionDigits: 0 }); };

  document.querySelectorAll('canvas[data-chart]').forEach(function (canvas) {
    var cfg;
    try { cfg = JSON.parse(canvas.dataset.chart); } catch (e) { return; }
    var round = cfg.type === 'doughnut';
    var datasets = cfg.datasets.map(function (d, i) {
      var o = { label: d.label, data: d.data };
      if (round) { o.backgroundColor = d.colors || palette; o.borderWidth = 2; }
      else { o.backgroundColor = d.color || palette[i % palette.length]; o.borderColor = d.color || palette[i % palette.length]; o.borderRadius = 5; }
      return o;
    });
    new Chart(canvas, {
      type: cfg.type,
      data: { labels: cfg.labels, datasets: datasets },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: {
          legend: { display: round || datasets.length > 1, position: 'bottom' },
          tooltip: { callbacks: { label: function (c) {
            var v = c.parsed.y !== undefined ? c.parsed.y : c.parsed;
            return ' ' + (cfg.money ? peso(v) : v) + (round ? ' (' + c.label + ')' : ''); } } }
        },
        scales: round ? {} : { y: { beginAtZero: true, ticks: { callback: function (v) { return cfg.money ? peso(v) : v; } } } }
      }
    });
  });
})();
