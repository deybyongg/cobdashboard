new Chart(document.getElementById('stageChart'), {
    type: 'bar',
    data: {
        labels: chartLabels,
        datasets: [
            {
                label: 'Application',
                data: applicationData,
                backgroundColor: '#3498db'
            },
            {
                label: 'System Wide',
                data: systemWideData,
                backgroundColor: '#2ecc71'
            },
            {
                label: 'Reporting',
                data: reportingData,
                backgroundColor: '#e74c3c'
            },
            {
                label: 'Start of Day',
                data: startOfDayData,
                backgroundColor: '#9b59b6'
            },
            {
                label: 'Online',
                data: onlineData,
                backgroundColor: '#f39c12'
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
                    font: {
                        size: 12,
                        weight: '600'
                    }
                }
            },

            tooltip: {
                callbacks: {
                    label: function(context) {

                        const value = context.raw;

                        const hours = Math.floor(value / 60);
                        const minutes = Math.round(value % 60);

                        const hh = String(hours).padStart(2, '0');
                        const mm = String(minutes).padStart(2, '0');

                        return `${context.dataset.label}: ${hh}:${mm}`;
                    }
                }
            }
        },
        scales: {
            y: {
                ticks: {
                    callback: function(value) {

                        const hours = Math.floor(value / 60);
                        const minutes = Math.round(value % 60);

                        const hh = String(hours).padStart(2, '0');
                        const mm = String(minutes).padStart(2, '0');

                        return `${hh}:${mm}`;
                    }
                },

                title: {
                    display: true,
                    text: 'Duration (HH:MM)'
                }
            }
        }
    }
});

new Chart(document.getElementById('totalChart'), {
    type: 'line',
    data: {
        labels: chartLabels,
        datasets: [
            {
                label: 'Total Duration',
                data: totalDurationData,
                borderColor: '#2ecc71',
                backgroundColor: 'rgba(46, 204, 113, 0.2)',
                tension: 0.4,
                fill: true
            },
            {
                label: 'Stage Duration',
                data: stageDurationData,
                borderColor: '#e74c3c',
                backgroundColor: 'rgba(231, 76, 60, 0.2)',
                tension: 0.4,
                fill: true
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
                    font: {
                        size: 12,
                        weight: '600'
                    }
                }
            },
            tooltip: {
                callbacks: {
                    label: function(context) {

                        const value = context.raw;

                        const hours = Math.floor(value / 60);
                        const minutes = Math.round(value % 60);

                        const hh = String(hours).padStart(2, '0');
                        const mm = String(minutes).padStart(2, '0');

                        return `${context.dataset.label}: ${hh}:${mm}`;
                    }
                }
            }
        },
        scales: {
            y: {
                ticks: {
                    callback: function(value) {

                        const hours = Math.floor(value / 60);
                        const minutes = Math.round(value % 60);

                        const hh = String(hours).padStart(2, '0');
                        const mm = String(minutes).padStart(2, '0');

                        return `${hh}:${mm}`;
                    }
                },

                title: {
                    display: true,
                    text: 'Duration (HH:MM)'
                }
            }
        }
    }
});
