/**
 * LA GÓTICA - Dashboard Component
 * Vista principal del administrador con métricas y gráficas
 */

const Dashboard = {
    chartInstance: null,
    
    async render(container) {
        const res = await API.getDashboard();
        const data = res.data;
        
        container.innerHTML = `
            <div class="page-header">
                <div>
                    <h1>Dashboard</h1>
                    <p class="page-subtitle">Resumen general del sistema</p>
                </div>
            </div>
            
            <div class="metrics-grid" id="metrics-grid">
                <div class="metric-card">
                    <div class="metric-icon">👥</div>
                    <div class="metric-value">${data.totals.cobradores_activos}</div>
                    <div class="metric-label">Cobradores Activos</div>
                </div>
                <div class="metric-card">
                    <div class="metric-icon">📋</div>
                    <div class="metric-value">${data.totals.clientes_activos}</div>
                    <div class="metric-label">Clientes Activos</div>
                </div>
                <div class="metric-card gold">
                    <div class="metric-icon">💳</div>
                    <div class="metric-value">${data.totals.cartulinas_activas}</div>
                    <div class="metric-label">Cartulinas Activas</div>
                </div>
                <div class="metric-card">
                    <div class="metric-icon">💰</div>
                    <div class="metric-value">${Utils.formatMoney(data.totals.monto_total_prestado)}</div>
                    <div class="metric-label">Total Prestado</div>
                </div>
                <div class="metric-card gold">
                    <div class="metric-icon">✅</div>
                    <div class="metric-value">${Utils.formatMoney(data.totals.monto_total_recuperado)}</div>
                    <div class="metric-label">Total Recuperado</div>
                </div>
                <div class="metric-card ${data.totals.saldo_pendiente_total > 0 ? 'danger' : ''}">
                    <div class="metric-icon">📌</div>
                    <div class="metric-value">${Utils.formatMoney(data.totals.saldo_pendiente_total)}</div>
                    <div class="metric-label">Saldo Pendiente</div>
                </div>
            </div>
            
            <div class="chart-grid">
                <div class="chart-container">
                    <div class="chart-title">Ingresos vs Prestado (últimos 6 meses)</div>
                    <canvas id="chart-ingresos" height="250"></canvas>
                </div>
                <div class="chart-container">
                    <div class="chart-title">Cartulinas por Estado</div>
                    <canvas id="chart-estados" height="250"></canvas>
                </div>
            </div>
            
            <div class="detail-card">
                <div class="detail-header">
                    <h3>Últimos Abonos</h3>
                </div>
                <div class="detail-body">
                    ${data.ultimos_abonos.length === 0 ? `
                        <div class="empty-state">
                            <div class="empty-icon">📭</div>
                            <h3>No hay abonos registrados</h3>
                            <p>Los abonos aparecerán aquí cuando se registren pagos.</p>
                        </div>
                    ` : `
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Cliente</th>
                                        <th>Monto</th>
                                        <th>Fecha</th>
                                        <th>Hora</th>
                                        <th>Cobrador</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${data.ultimos_abonos.map(a => `
                                        <tr>
                                            <td>${Utils.escapeHtml(a.cliente_nombre)}</td>
                                            <td><strong>${Utils.formatMoney(a.monto)}</strong></td>
                                            <td>${Utils.formatDate(a.fecha_pago)}</td>
                                            <td>${a.hora_pago ? a.hora_pago.substring(0,5) : '-'}</td>
                                            <td>${Utils.escapeHtml(a.cobrador_nombre || '-')}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    `}
                </div>
            </div>
        `;
        
        // Inicializar gráficas
        this.initCharts(data);
    },
    
    initCharts(data) {
        // Cargar Chart.js si no está
        if (typeof Chart === 'undefined') {
            Utils.loadScript('https://cdn.jsdelivr.net/npm/chart.js').then(() => {
                this.createCharts(data);
            });
        } else {
            this.createCharts(data);
        }
    },
    
    createCharts(data) {
        // Gráfica de ingresos vs prestado
        const ctx1 = document.getElementById('chart-ingresos');
        if (!ctx1) return;
        
        if (this.chartInstance) this.chartInstance.destroy();
        
        const meses = data.chart_ingresos.map(m => {
            const [year, month] = m.mes.split('-');
            const months = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
            return months[parseInt(month) - 1] + ' ' + year;
        });
        
        this.chartInstance = new Chart(ctx1, {
            type: 'bar',
            data: {
                labels: meses,
                datasets: [
                    {
                        label: 'Prestado',
                        data: data.chart_ingresos.map(m => m.prestado),
                        backgroundColor: 'rgba(46, 125, 50, 0.7)',
                        borderColor: '#2E7D32',
                        borderWidth: 1
                    },
                    {
                        label: 'Recuperado',
                        data: data.chart_ingresos.map(m => m.recuperado),
                        backgroundColor: 'rgba(255, 215, 0, 0.7)',
                        borderColor: '#FFD700',
                        borderWidth: 1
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
                        ticks: {
                            callback: v => '$' + v.toLocaleString()
                        }
                    }
                }
            }
        });
        
        // Gráfica de torta: cartulinas por estado
        const ctx2 = document.getElementById('chart-estados');
        if (!ctx2) return;
        
        const estados = data.cartulinas_por_estado || [];
        const colors = { 'activa': '#4CAF50', 'pagada': '#FFD700', 'inactiva': '#9E9E9E' };
        
        new Chart(ctx2, {
            type: 'doughnut',
            data: {
                labels: estados.map(e => Utils.capitalize(e.estado)),
                datasets: [{
                    data: estados.map(e => parseInt(e.total)),
                    backgroundColor: estados.map(e => colors[e.estado] || '#9E9E9E'),
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: ctx => {
                                const e = estados[ctx.dataIndex];
                                return `${Utils.capitalize(e.estado)}: ${e.total} (${Utils.formatMoney(e.monto)})`;
                            }
                        }
                    }
                }
            }
        });
    }
};
