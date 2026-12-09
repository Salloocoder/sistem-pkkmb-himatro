// assets/js/statistik.js
(() => {
    'use strict';

    const dataEl = document.getElementById('stat-data');
    if (!dataEl) return;

    if (typeof Chart === 'undefined') {
        document.getElementById('chart-warning').classList.remove('d-none');
        return;
    }

    const hasDatalabels = typeof ChartDataLabels !== 'undefined';
    if (hasDatalabels) Chart.register(ChartDataLabels);

    let data = {};
    try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }

    const NAVY = '#022060';
    const YELLOW = '#ffed37';
    const RED = '#ef4444';
    const PALETTE = [NAVY, '#3b82f6', YELLOW, '#9fb3d9', RED, '#d1b800'];
    const addLegendTextGap = (items) =>
        items.map((item) => ({ ...item, text: `\u00a0\u00a0${item.text}` }));

    Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
    Chart.defaults.color = '#475569'; 
    Chart.defaults.font.size = 12;

    const getGradient = (ctx, chartArea) => {
        if (!chartArea) return NAVY;
        const gradient = ctx.createLinearGradient(0, chartArea.bottom, 0, chartArea.top);
        gradient.addColorStop(0, '#022060');
        gradient.addColorStop(1, '#2563eb');
        return gradient;
    };

    function render(id, config) {
        const canvas = document.getElementById(id);
        if (!canvas) return null;
        return new Chart(canvas, config);
    }

    // =====================================================================
    // CUSTOM PLUGIN: Garis Panah Keluar
    // =====================================================================
    const outlabelsPlugin = {
        id: 'customOutlabels',
        afterDraw(chart) {
            const { ctx } = chart;
            const meta = chart.getDatasetMeta(0);
            if (!meta || !meta.data || meta.data.length === 0) return;

            meta.data.forEach((element, index) => {
                const value = chart.data.datasets[0].data[index];
                if (value === 0) return;

                const angle = (element.startAngle + element.endAngle) / 2;
                const radius = element.outerRadius;
                const centerX = element.x;
                const centerY = element.y;

                const startX = centerX + Math.cos(angle) * radius;
                const startY = centerY + Math.sin(angle) * radius;
                const elbowX = centerX + Math.cos(angle) * (radius + 20);
                const elbowY = centerY + Math.sin(angle) * (radius + 20);

                const isRight = Math.cos(angle) > 0;
                const endX = elbowX + (isRight ? 15 : -15);
                const endY = elbowY;

                ctx.save();
                ctx.beginPath();
                ctx.moveTo(startX, startY);
                ctx.lineTo(elbowX, elbowY);
                ctx.lineTo(endX, endY);
                ctx.strokeStyle = '#94a3b8'; 
                ctx.lineWidth = 1.5;
                ctx.stroke();
                ctx.restore();

                const text = `${value} Orang`;
                
                ctx.save();
                ctx.font = "bold 11px Inter, sans-serif"; 
                ctx.fillStyle = NAVY;
                ctx.textBaseline = "middle";
                ctx.textAlign = isRight ? "left" : "right";
                const textX = isRight
                    ? Math.min(endX + 5, chart.width - 6)
                    : Math.max(endX - 5, 6);
                const maxTextWidth = isRight
                    ? chart.width - textX - 6
                    : textX - 6;
                ctx.fillText(text, textX, endY, Math.max(1, maxTextWidth));
                ctx.restore();
            });
        }
    };

    // =====================================================================
    // 1. DONUT CHARTS (Diperbesar)
    // =====================================================================
    function donutChart(id, series) {
        if (!series || series.values.every(v => v === 0)) {
            document.getElementById(id).parentElement.innerHTML = '<div class="h-100 d-flex align-items-center justify-content-center text-muted small">Belum ada data</div>';
            return;
        }
        const chart = render(id, {
            type: 'doughnut',
            plugins: [outlabelsPlugin],
            data: {
                labels: series.labels,
                datasets: [{ 
                    data: series.values, 
                    backgroundColor: PALETTE, 
                    borderWidth: 2, 
                    borderColor: '#fff', 
                    hoverOffset: 4 
                }]
            },
            options: {
                responsive: true, 
                maintainAspectRatio: false,
                cutout: '70%', // Lubang lebih besar (donat lebih ramping)
                layout: { padding: 35 },
                plugins: { 
                    legend: { display: false },
                    tooltip: { enabled: false }, 
                    datalabels: { display: false } 
                }
            }
        });

        const legend = document.getElementById(`${id}-legend`);
        if (!chart || !legend) return;

        legend.replaceChildren();
        const colors = chart.data.datasets[0].backgroundColor;
        chart.data.labels.forEach((label, index) => {
            const item = document.createElement('span');
            item.className = 'chart-legend-item';
            item.setAttribute('role', 'listitem');

            const marker = document.createElement('span');
            marker.className = 'chart-legend-marker';
            marker.style.backgroundColor = colors[index % colors.length];

            const text = document.createElement('span');
            text.textContent = label;

            item.append(marker, text);
            legend.append(item);
        });
    }

    donutChart('chart-status', data.status);
    donutChart('chart-gender', data.gender);
    donutChart('chart-minat', data.minat);

    // =====================================================================
    // 2. BAR CHART VERTIKAL (PRODI) - Teks Lurus & Word Wrap
    // =====================================================================
    if (!data.prodi || data.prodi.values.every(v => v === 0)) {
        document.getElementById('chart-prodi').parentElement.innerHTML = '<div class="h-100 d-flex align-items-center justify-content-center text-muted small">Belum ada data</div>';
    } else {
        const maxVal = Math.max(...data.prodi.values);
        const yMax = maxVal < 5 ? 5 : undefined;

        render('chart-prodi', {
            type: 'bar',
            data: {
                labels: data.prodi.labels,
                datasets: [{
                    data: data.prodi.values,
                    backgroundColor: (ctx) => getGradient(ctx.chart.ctx, ctx.chart.chartArea),
                    borderRadius: 6,
                    maxBarThickness: 45
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                layout: { padding: { top: 20, bottom: 10 } },
                plugins: { 
                    legend: { display: false },
                    datalabels: { 
                        display: hasDatalabels, anchor: 'end', align: 'top', offset: 4, 
                        color: NAVY, font: { weight: 'bold', size: 13 } 
                    }
                },
                scales: {
                    y: { beginAtZero: true, max: yMax, display: false },
                    x: { 
                        grid: { display: false }, 
                        border: { display: false }, 
                        ticks: { 
                            font: { weight: '600', size: 10 },
                            maxRotation: 0, // KUNCI: Tidak miring
                            minRotation: 0,
                            autoSkip: false, // Tampilkan semua label
                            callback: function(value) {
                                // Pecah teks jika lebih dari 15 karakter
                                const label = this.getLabelForValue(value);
                                const words = label.split(' ');
                                const lines = [];
                                let currentLine = '';
                                
                                words.forEach(word => {
                                    if ((currentLine + word).length > 15) {
                                        if(currentLine) lines.push(currentLine.trim());
                                        currentLine = word + ' ';
                                    } else {
                                        currentLine += word + ' ';
                                    }
                                });
                                if(currentLine) lines.push(currentLine.trim());
                                return lines; // Return array untuk membuat baris baru
                            }
                        } 
                    }
                }
            }
        });
    }

    // =====================================================================
    // 3. BAR CHART HORIZONTAL (PROVINSI & KABUPATEN)
    // =====================================================================
    function horizontalBar(id, series) {
        if (!series || series.values.every(v => v === 0)) {
            document.getElementById(id).parentElement.innerHTML = '<div class="h-100 d-flex align-items-center justify-content-center text-muted small">Belum ada data</div>';
            return;
        }
        const maxVal = Math.max(...series.values);
        const xMax = maxVal < 5 ? 5 : undefined;

        render(id, {
            type: 'bar',
            data: {
                labels: series.labels,
                datasets: [{
                    data: series.values,
                    backgroundColor: (ctx) => getGradient(ctx.chart.ctx, ctx.chart.chartArea),
                    borderRadius: 6,
                    maxBarThickness: 28
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                indexAxis: 'y',
                layout: { padding: { right: 35, left: 5 } },
                plugins: { 
                    legend: { display: false },
                    datalabels: {
                        display: hasDatalabels, anchor: 'end', align: 'right', offset: 6,
                        color: NAVY, font: { weight: 'bold', size: 13 },
                        formatter: (val) => val
                    }
                },
                scales: {
                    x: { beginAtZero: true, max: xMax, display: false, grid: { display: false }, border: { display: false } },
                    y: { grid: { display: false }, border: { display: false }, ticks: { padding: 15, font: { size: 11, weight: '600' } } }
                }
            }
        });
    }

    horizontalBar('chart-provinsi', data.provinsi);
    horizontalBar('chart-kabupaten', data.kabupaten);

    // =====================================================================
    // 4. LINE CHART (HARIAN)
    // =====================================================================
    if (!data.harian || data.harian.values.every(v => v === 0)) {
        document.getElementById('chart-harian').parentElement.innerHTML = '<div class="h-100 d-flex align-items-center justify-content-center text-muted small">Belum ada data</div>';
    } else {
        render('chart-harian', {
            type: 'line',
            data: {
                labels: data.harian.labels,
                datasets: [{
                    data: data.harian.values,
                    borderColor: NAVY,
                    backgroundColor: 'rgba(2, 32, 96, 0.08)',
                    fill: true, tension: 0.4, pointRadius: 0, pointHoverRadius: 6, borderWidth: 3
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false }, datalabels: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { precision: 0 } },
                    x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } }
                }
            }
        });
    }

    // =====================================================================
    // 5. STACKED BAR (SESI)
    // =====================================================================
    const s = data.sesi;
    const sesiEmpty = !s || !s.labels || s.labels.length === 0 || [s.hadir, s.terlambat, s.izin, s.tidak_hadir].every(arr => arr.every(v => v === 0));
    if (sesiEmpty) {
        document.getElementById('chart-sesi').parentElement.innerHTML = '<div class="h-100 d-flex align-items-center justify-content-center text-muted small">Belum ada data</div>';
    } else {
        render('chart-sesi', {
            type: 'bar',
            data: {
                labels: s.labels,
                datasets: [
                    { label: 'Hadir', data: s.hadir, backgroundColor: NAVY, maxBarThickness: 35 },
                    { label: 'Terlambat', data: s.terlambat, backgroundColor: YELLOW, maxBarThickness: 35 },
                    { label: 'Izin', data: s.izin, backgroundColor: '#9fb3d9', maxBarThickness: 35 },
                    { label: 'Tidak hadir', data: s.tidak_hadir, backgroundColor: RED, maxBarThickness: 35 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { 
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            padding: 20,
                            generateLabels: (chart) => addLegendTextGap(
                                Chart.defaults.plugins.legend.labels.generateLabels(chart)
                            )
                        }
                    },
                    datalabels: { display: false } 
                },
                scales: {
                    x: { stacked: true, grid: { display: false }, border: { display: false } },
                    y: { stacked: true, beginAtZero: true, grid: { color: '#f1f5f9' }, border: { display: false }, ticks: { precision: 0 } }
                }
            }
        });
    }
})();