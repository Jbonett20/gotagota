/**
 * LA GÓTICA - Reports Component
 * Reportes y estadísticas visuales
 */

const Reports = {
    chartInstances: [],
    
    async render(container) {
        const user = Utils.getUserFromToken();
        
        if (user && user.rol === 'admin') {
            await this.renderAdmin(container);
        } else {
            container.innerHTML = `
                <div class="empty-state">
                    <div class="empty-icon">📈</div>
                    <h3>Reportes</h3>
                    <p>Solo el administrador puede acceder a los reportes.</p>
                </div>
            `;
        }
    },
    
    async renderAdmin(container) {
        const res = await API.getDashboard();
        const data = res.data;
        
        container.innerHTML = `
            <div class="page-header">
                <div>
                    <h1>Reportes</h1>
                    <p class="page-subtitle">Estadísticas del sistema</p>
                </div>
                <div style="display:flex;gap:var(--spacing-sm);flex-wrap:wrap">
                    <button class="btn btn-outline" onclick="Reports.downloadExport('general')">📥 Exportar General</button>
                    <button class="btn btn-outline" onclick="Reports.downloadExport('cobradores')">📥 Exportar Cobradores</button>
                    <button class="btn btn-outline" onclick="Reports.downloadExport('clientes')">📥 Exportar Clientes</button>
                </div>
            </div>
            
            <div class="metrics-grid">
                <div class="metric-card gold">
                    <div class="metric-value">${Utils.formatMoney(data.totals.monto_total_prestado)}</div>
                    <div class="metric-label">Total Prestado Histórico</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value">${Utils.formatMoney(data.totals.monto_total_recuperado)}</div>
                    <div class="metric-label">Total Recuperado</div>
                </div>
                <div class="metric-card ${data.totals.saldo_pendiente_total > 0 ? 'danger' : ''}">
                    <div class="metric-value">${Utils.formatMoney(data.totals.saldo_pendiente_total)}</div>
                    <div class="metric-label">Saldo Pendiente</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value">${data.totals.cartulinas_activas}</div>
                    <div class="metric-label">Cartulinas Activas</div>
                </div>
            </div>
            
            <div class="chart-grid">
                <div class="chart-container" style="grid-column:1/-1">
                    <div class="chart-title">Tendencia: Prestado vs Recuperado (últimos 6 meses)</div>
                    <canvas id="chart-report-trend" height="300"></canvas>
                </div>
            </div>
        `;
        
        this.initCharts(data);
    },
    
    initCharts(data) {
        if (typeof Chart === 'undefined') {
            Utils.loadScript('https://cdn.jsdelivr.net/npm/chart.js').then(() => {
                this.createChart(data);
            });
        } else {
            this.createChart(data);
        }
    },
    
    createChart(data) {
        this.chartInstances.forEach(c => c.destroy());
        this.chartInstances = [];
        
        const ctx = document.getElementById('chart-report-trend');
        if (!ctx) return;
        
        const meses = data.chart_ingresos.map(m => {
            const [year, month] = m.mes.split('-');
            const months = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
            return months[parseInt(month) - 1];
        });
        
        const chart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: meses,
                datasets: [
                    {
                        label: 'Prestado',
                        data: data.chart_ingresos.map(m => m.prestado),
                        borderColor: '#2E7D32',
                        backgroundColor: 'rgba(46,125,50,0.1)',
                        fill: true,
                        tension: 0.3
                    },
                    {
                        label: 'Recuperado',
                        data: data.chart_ingresos.map(m => m.recuperado),
                        borderColor: '#FFD700',
                        backgroundColor: 'rgba(255,215,0,0.1)',
                        fill: true,
                        tension: 0.3
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'top' }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: v => '$' + v.toLocaleString() }
                    }
                }
            }
        });
        
        this.chartInstances.push(chart);
    },
    
    /**
     * Descargar reporte CSV con fetch (envía token JWT en header)
     */
    async downloadExport(tipo) {
        const token = localStorage.getItem('lagotica_token');
        if (!token) { Utils.showToast('Debe iniciar sesión', 'error'); return; }
        
        try {
            const response = await fetch(`/misproyectos/gotagota/api/reports/export?tipo=${tipo}`, {
                headers: { 'Authorization': `Bearer ${token}` }
            });
            
            if (!response.ok) {
                const err = await response.json().catch(() => ({}));
                throw new Error(err.message || 'Error al descargar');
            }
            
            const blob = await response.blob();
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `reporte_${tipo}_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
            
            Utils.showToast(`Reporte ${tipo} descargado`);
        } catch (error) {
            Utils.showToast(error.message, 'error');
        }
    }
};
