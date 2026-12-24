import Chart from 'chart.js/auto';

function getThemeColors() {
    const isDark = document.documentElement.classList.contains('dark');

    return {
        text: isDark ? '#94a3b8' : '#64748b',
        grid: isDark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.22)',
        tooltipBg: isDark ? '#0f172a' : '#ffffff',
        tooltipText: isDark ? '#f1f5f9' : '#0f172a',
        tooltipBorder: isDark ? '#334155' : '#e2e8f0',
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('dashboardChart', (config) => ({
        chart: null,
        observer: null,

        init() {
            this.$nextTick(() => this.renderChart());

            this.observer = new MutationObserver(() => {
                if (this.chart) {
                    this.applyTheme();
                    this.chart.update('none');
                }
            });

            this.observer.observe(document.documentElement, {
                attributes: true,
                attributeFilter: ['class'],
            });
        },

        renderChart() {
            const canvas = this.$refs.canvas;
            if (!canvas) return;

            if (this.chart) {
                this.chart.destroy();
            }

            const theme = getThemeColors();
            const isHorizontal = Boolean(config.horizontal);
            const isCircular = config.type === 'doughnut' || config.type === 'pie';

            const options = {
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 350 },
                interaction: isCircular ? {} : { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        display: config.showLegend ?? true,
                        position: config.legendPosition ?? 'bottom',
                        labels: {
                            color: theme.text,
                            boxWidth: 10,
                            boxHeight: 10,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 14,
                            font: {
                                family: '"DM Sans", system-ui, sans-serif',
                                size: 11,
                                weight: '500',
                            },
                        },
                    },
                    tooltip: {
                        backgroundColor: theme.tooltipBg,
                        titleColor: theme.tooltipText,
                        bodyColor: theme.tooltipText,
                        borderColor: theme.tooltipBorder,
                        borderWidth: 1,
                        padding: 10,
                        cornerRadius: 10,
                        titleFont: { family: '"DM Sans", system-ui, sans-serif', size: 11, weight: '700' },
                        bodyFont: { family: '"DM Sans", system-ui, sans-serif', size: 11 },
                    },
                },
            };

            if (isCircular) {
                options.cutout = config.cutout ?? '64%';
            } else {
                options.indexAxis = isHorizontal ? 'y' : 'x';
                options.scales = {
                    x: {
                        stacked: Boolean(config.stacked),
                        beginAtZero: true,
                        grid: {
                            display: isHorizontal,
                            color: theme.grid,
                        },
                        border: { display: false },
                        ticks: {
                            color: theme.text,
                            precision: 0,
                            maxRotation: 0,
                            autoSkip: true,
                            maxTicksLimit: isHorizontal ? 6 : 12,
                            font: { family: '"DM Sans", system-ui, sans-serif', size: 10 },
                        },
                    },
                    y: {
                        stacked: Boolean(config.stacked),
                        beginAtZero: true,
                        grid: {
                            display: !isHorizontal,
                            color: theme.grid,
                        },
                        border: { display: false },
                        ticks: {
                            color: theme.text,
                            precision: 0,
                            font: { family: '"DM Sans", system-ui, sans-serif', size: 10 },
                        },
                    },
                };
            }

            this.chart = new Chart(canvas, {
                type: config.type ?? 'line',
                data: {
                    labels: config.labels ?? [],
                    datasets: config.datasets ?? [],
                },
                options,
            });
        },

        applyTheme() {
            const theme = getThemeColors();
            const o = this.chart.options;

            if (o.plugins?.legend?.labels) {
                o.plugins.legend.labels.color = theme.text;
            }
            if (o.plugins?.tooltip) {
                o.plugins.tooltip.backgroundColor = theme.tooltipBg;
                o.plugins.tooltip.titleColor = theme.tooltipText;
                o.plugins.tooltip.bodyColor = theme.tooltipText;
                o.plugins.tooltip.borderColor = theme.tooltipBorder;
            }
            if (o.scales?.x) {
                o.scales.x.grid.color = theme.grid;
                o.scales.x.ticks.color = theme.text;
            }
            if (o.scales?.y) {
                o.scales.y.grid.color = theme.grid;
                o.scales.y.ticks.color = theme.text;
            }
        },

        destroy() {
            this.observer?.disconnect();
            this.chart?.destroy();
            this.chart = null;
        },
    }));
});