/**
 * LA GÓTICA - Cuotas Virtual Component
 * Vista de timeline de cuotas individuales con colores
 */

const CuotasVirtual = {
    cartulinaId: null,
    currentPage: 1,
    perPage: 5,
    allCuotas: [],
    resumenData: {},
    cardCache: {},
    
    /**
     * Renderizar la vista de cuotas en el detalle de cartulina
     */
    async render(container, cardId) {
        this.cartulinaId = cardId;
        
        try {
            const res = await API.get(`/loan-cards/${cardId}/cuotas`);
            const { cuotas, resumen } = res.data;
            this.allCuotas = cuotas;
            this.resumenData = resumen;
            this.currentPage = 1;
            
            // También obtener datos de la cartulina
            const cardRes = await API.getLoanCard(cardId);
            const card = cardRes.data;
            
            this.cardCache = card;
            this.renderPage(container, card);
            
        } catch (error) {
            container.innerHTML = `
                <div class="empty-state">
                    <div class="empty-icon">⚠️</div>
                    <p>Error al cargar cuotas: ${error.message}</p>
                </div>
            `;
        }
    },
    
    /**
     * Renderizar página actual de cuotas
     */
    renderPage(container, card) {
        const cuotas = this.allCuotas;
        const resumen = this.resumenData;
        const totalPages = Math.ceil(cuotas.length / this.perPage);
        const start = (this.currentPage - 1) * this.perPage;
        const end = start + this.perPage;
        const pageCuotas = cuotas.slice(start, end);
        
        container.innerHTML = `
            <div class="detail-card">
                <div class="detail-header">
                    <div>
                        <h3>📅 Cartulina Virtual - Cuotas</h3>
                        <span style="font-size:var(--font-size-sm);color:var(--gray-500)">
                            ${Utils.capitalize(card.frecuencia)} · ${Utils.formatMoney(card.monto_inicial)} + ${card.interes_porcentaje}% interés
                        </span>
                    </div>
                    <div style="display:flex;gap:var(--spacing-sm);align-items:center;flex-wrap:wrap">
                        <span class="badge badge-active">${resumen.pagadas || 0} pagadas</span>
                        <span class="badge badge-pending" style="background:#FFF8E1;color:#F57C00">${resumen.pendientes || 0} pendientes</span>
                        ${resumen.atrasadas > 0 ? `
                            <span class="badge" style="background:#FFEBEE;color:#D32F2F">${resumen.atrasadas} atrasadas</span>
                            <button class="btn btn-sm btn-danger" onclick="CuotasVirtual.payAllLate()">
                                Pagar ${resumen.atrasadas} atrasadas
                            </button>
                        ` : ''}
                        <span style="font-size:var(--font-size-xs);color:var(--gray-500)">${cuotas.length} cuotas</span>
                    </div>
                </div>
                <div class="detail-body">
                    ${cuotas.length === 0 ? `
                        <div class="empty-state"><p>No hay cuotas generadas</p></div>
                    ` : `
                        <div class="cuotas-timeline" id="cuotas-timeline">
                            ${pageCuotas.map(c => this.renderCuota(c)).join('')}
                        </div>
                        
                        ${totalPages > 1 ? `
                            <div class="pagination" style="margin-top:var(--spacing-md)">
                                <button ${this.currentPage <= 1 ? 'disabled' : ''} 
                                        onclick="CuotasVirtual.goPage(${this.currentPage - 1})">‹ Anterior</button>
                                ${Array.from({length: totalPages}, (_, i) => i + 1).map(p => `
                                    <button class="${p === this.currentPage ? 'active' : ''}" 
                                            onclick="CuotasVirtual.goPage(${p})">${p}</button>
                                `).join('')}
                                <button ${this.currentPage >= totalPages ? 'disabled' : ''} 
                                        onclick="CuotasVirtual.goPage(${this.currentPage + 1})">Siguiente ›</button>
                                <span class="page-info">Pág ${this.currentPage} de ${totalPages}</span>
                            </div>
                        ` : ''}
                    `}
                </div>
            </div>
        `;
    },
    
    /**
     * Ir a una página específica
     */
    goPage(page) {
        this.currentPage = page;
        const container = document.getElementById('cuotas-section');
        if (container && this.cardCache) {
            this.renderPage(container, this.cardCache);
        }
    },
    
    /**
     * Renderizar una cuota individual
     */
    renderCuota(cuota) {
        const isLate = cuota.estado === 'atrasada';
        const isPaid = cuota.estado === 'pagada';
        const isPending = cuota.estado === 'pendiente';
        const today = new Date().toISOString().split('T')[0];
        const isToday = cuota.fecha_programada === today;
        
        let colorClass = 'cuota-pendiente';
        let statusText = 'Pendiente';
        
        if (isPaid) { colorClass = 'cuota-pagada'; statusText = '✅ Pagada'; }
        else if (isLate) { colorClass = 'cuota-atrasada'; statusText = '🔴 Atrasada'; }
        else if (isToday) { colorClass = 'cuota-hoy'; statusText = '📌 Hoy'; }
        
        const fecha = new Date(cuota.fecha_programada + 'T12:00:00');
        const diaSemana = fecha.toLocaleDateString('es-CO', { weekday: 'short' });
        const diaMes = fecha.toLocaleDateString('es-CO', { day: 'numeric', month: 'short' });
        
        return `
            <div class="cuota-item ${colorClass}" id="cuota-${cuota.id}">
                <div class="cuota-indicator"></div>
                <div class="cuota-content">
                    <div class="cuota-header">
                        <span class="cuota-numero">Cuota #${cuota.numero_cuota}</span>
                        <span class="cuota-status">${statusText}</span>
                    </div>
                    <div class="cuota-body">
                        <span class="cuota-fecha">${diaSemana}, ${diaMes}</span>
                        <span class="cuota-monto"><strong>${Utils.formatMoney(cuota.monto_cuota)}</strong></span>
                    </div>
                    ${cuota.fecha_pago_real ? `
                        <div class="cuota-footer">
                            <small>Pagado el: ${Utils.formatDate(cuota.fecha_pago_real)}</small>
                        </div>
                    ` : ''}
                </div>
                ${!isPaid ? `
                    <div class="cuota-action">
                        <button class="btn btn-sm ${isLate ? 'btn-danger' : 'btn-gold'}" 
                                onclick="CuotasVirtual.payCuota('${cuota.id}')">
                            Pagar
                        </button>
                    </div>
                ` : `
                    <div class="cuota-action">
                        <span class="badge badge-pagada">Pagada</span>
                    </div>
                `}
            </div>
        `;
    },
    
    /**
     * Pagar una cuota individual
     */
    async payCuota(cuotaId) {
        try {
            const res = await API.post('/payments/pay-cuota', { cuota_id: cuotaId });
            Utils.showToast(res.message, 'success');
            
            // Recargar vista de cuotas
            const container = document.getElementById('cuotas-section');
            if (container) await this.render(container, this.cartulinaId);
            
            // Recargar info de la cartulina
            const pageContent = document.getElementById('page-content');
            if (window.location.hash.includes('loan-cards/detail')) {
                await LoanCards.renderDetail(pageContent);
            }
        } catch (error) {
            Utils.showToast(error.message, 'error');
        }
    },
    
    /**
     * Pagar todas las cuotas atrasadas
     */
    async payAllLate() {
        const confirmed = await Utils.confirm('¿Pagar todas las cuotas atrasadas?');
        if (!confirmed) return;
        
        try {
            const res = await API.post('/payments/pay-atrasadas', { 
                cartulina_id: this.cartulinaId 
            });
            Utils.showToast(res.message, 'success');
            
            const container = document.getElementById('cuotas-section');
            if (container) await this.render(container, this.cartulinaId);
            
            const pageContent = document.getElementById('page-content');
            if (window.location.hash.includes('loan-cards/detail')) {
                await LoanCards.renderDetail(pageContent);
            }
        } catch (error) {
            Utils.showToast(error.message, 'error');
        }
    }
};
