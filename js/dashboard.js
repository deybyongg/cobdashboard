function formatDuration(value) {
    const totalMinutes = Math.round(Number(value) || 0);
    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;

    return `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`;
}

const stageThresholds = [
    { key: 'application', label: 'Application' },
    { key: 'systemWide', label: 'System Wide' },
    { key: 'reporting', label: 'Reporting' },
    { key: 'startOfDay', label: 'Start of Day' },
    { key: 'online', label: 'Online' }
];

const stageThresholdValues = stageThresholds.map(stage => thresholds[stage.key]);

const stageThresholdMarkers = {
    id: 'stageThresholdMarkers',
    afterDatasetsDraw(chart) {
        const { ctx, chartArea, scales } = chart;
        const yScale = scales.y;

        ctx.save();
        ctx.beginPath();
        ctx.rect(chartArea.left, chartArea.top, chartArea.right - chartArea.left, chartArea.bottom - chartArea.top);
        ctx.clip();
        ctx.strokeStyle = '#263648';
        ctx.lineWidth = 2;
        ctx.setLineDash([4, 3]);

        chart.data.datasets.forEach((dataset, datasetIndex) => {
            const threshold = stageThresholdValues[datasetIndex];
            const meta = chart.getDatasetMeta(datasetIndex);

            if (threshold === undefined || threshold > yScale.max) {
                return;
            }

            meta.data.forEach(bar => {
                const markerWidth = Math.max(8, (bar.width || 12) * 0.8);
                const y = yScale.getPixelForValue(threshold);

                ctx.beginPath();
                ctx.moveTo(bar.x - markerWidth / 2, y);
                ctx.lineTo(bar.x + markerWidth / 2, y);
                ctx.stroke();
            });
        });

        ctx.restore();
    }
};

const stageCanvas = document.getElementById('stageChart');
if (stageCanvas) {
    new Chart(stageCanvas, {
        type: 'bar',
        data: {
            labels: chartLabels,
            datasets: [
                { label: 'Application', data: applicationData, backgroundColor: '#3498db' },
                { label: 'System Wide', data: systemWideData, backgroundColor: '#2ecc71' },
                { label: 'Reporting', data: reportingData, backgroundColor: '#e74c3c' },
                { label: 'Start of Day', data: startOfDayData, backgroundColor: '#9b59b6' },
                { label: 'Online', data: onlineData, backgroundColor: '#f39c12' }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                stageThresholdMarkers: { values: stageThresholdValues },
                legend: {
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        boxWidth: 7,
                        boxHeight: 7,
                        padding: 10,
                        font: { size: 12, weight: '600' }
                    }
                },
                tooltip: {
                    callbacks: {
                        label(context) {
                            const threshold = stageThresholdValues[context.datasetIndex];
                            return `${context.dataset.label}: ${formatDuration(context.raw)} (limit: ${formatDuration(threshold)})`;
                        }
                    }
                }
            },
            scales: {
                y: {
                    suggestedMax: Math.max(...stageThresholdValues),
                    ticks: { callback: value => formatDuration(value) },
                    title: { display: true, text: 'Duration (HH:MM)' }
                }
            }
        },
        plugins: [stageThresholdMarkers]
    });
}

const totalCanvas = document.getElementById('totalChart');
if (totalCanvas) {
    new Chart(totalCanvas, {
        type: 'line',
        data: {
            labels: chartLabels,
            datasets: [
                {
                    label: 'Total Duration',
                    data: totalDurationData,
                    borderColor: '#2ecc71',
                    tension: 0,
                    fill: false,
                    pointRadius: 2,
                    pointHoverRadius: 4
                },
                {
                    label: 'Stage Duration',
                    data: stageDurationData,
                    borderColor: '#e74c3c',
                    tension: 0,
                    fill: false,
                    pointRadius: 2,
                    pointHoverRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        boxWidth: 7,
                        boxHeight: 7,
                        padding: 10,
                        font: { size: 12, weight: '600' }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: context => `${context.dataset.label}: ${formatDuration(context.raw)}`
                    }
                }
            },
            scales: {
                y: {
                    ticks: { callback: value => formatDuration(value) },
                    title: { display: true, text: 'Duration (HH:MM)' }
                }
            }
        }
    });
}

const rangeSelect = document.getElementById('quick-range');
const startDateInput = document.getElementById('start-date');
const endDateInput = document.getElementById('end-date');

function syncDateRangeInputs() {
    const customRange = rangeSelect.value === 'custom';

    startDateInput.required = customRange;
    endDateInput.required = customRange;
    endDateInput.min = startDateInput.value;
    startDateInput.max = endDateInput.value;
}

rangeSelect.addEventListener('change', () => {
    if (rangeSelect.value !== 'custom') {
        startDateInput.value = '';
        endDateInput.value = '';
    }
    syncDateRangeInputs();
});

startDateInput.addEventListener('change', () => {
    if (startDateInput.value || endDateInput.value) {
        rangeSelect.value = 'custom';
    }
    syncDateRangeInputs();
});

endDateInput.addEventListener('change', () => {
    if (startDateInput.value || endDateInput.value) {
        rangeSelect.value = 'custom';
    }
    syncDateRangeInputs();
});

syncDateRangeInputs();

const refreshToggle = document.getElementById('refresh-toggle');
const refreshCountdown = document.getElementById('refresh-countdown');
if (refreshToggle && refreshCountdown) {
    let secondsUntilRefresh = 60;
    let refreshPaused = false;

    refreshToggle.addEventListener('click', () => {
        refreshPaused = !refreshPaused;
        refreshToggle.setAttribute('aria-pressed', String(refreshPaused));
        refreshToggle.querySelector('i').className = refreshPaused ? 'bi bi-play-fill' : 'bi bi-pause-fill';
        refreshToggle.querySelector('span').textContent = refreshPaused ? 'Resume refresh' : 'Pause refresh';
        refreshCountdown.textContent = refreshPaused
            ? '| Auto-refresh paused'
            : `| Refreshes in ${secondsUntilRefresh}s`;
    });

    window.setInterval(() => {
        if (refreshPaused) {
            return;
        }

        secondsUntilRefresh -= 1;
        if (secondsUntilRefresh <= 0) {
            window.location.reload();
            return;
        }

        refreshCountdown.textContent = `| Refreshes in ${secondsUntilRefresh}s`;
    }, 1000);
}
