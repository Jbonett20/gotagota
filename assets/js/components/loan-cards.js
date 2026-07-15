/**
 * LA GÓTICA - LoanCards Component
 * Gestión de cartulinas de préstamo
 */

const LoanCards = {
    currentPage: 1,
    filterEstado: '',
    
    async render(container) {
        const params = new URLSearchParams();
        if (this.filterEstado) params.set('estado', this.filterEstado);
        params.set('page', this.currentPage);
        
        const res = await API.getLoanCards('?' + params.toString());
        const data = res.data;
        const pag = res.pagination;
        
        container.innerHTML = `
            <div class="page-header">
                <div>
                    <h1>Cartulinas</h1>
                    <p class="page-subtitle">Gestión de préstamos</p>
                </div>
                <button class="btn btn-gold" onclick="LoanCards.showCreateModal()">+ Nueva Cartulina</button>
            </div>
            
            <div class="table-container">
                <div class="table-header">
                    <div class="table-search">
                        <select id="filter-estado" class="form-select" style="width:auto;padding:0.5rem">
                            <option value="">Todos los estados</option>
                            <option value="activa" ${this.filterEstado === 'activa' ? 'selected' : ''}>Activas</option>
                            <option value="pagada" ${this.filterEstado === 'pagada' ? 'selected' : ''}>Pagadas</option>
                            <option value="inactiva" ${this.filterEstado === 'inactiva' ? 'selected' : ''}>Inactivas</option>
                        </select>
                    </div>
                    <span class="sync-indicator">Total: ${pag.total} cartulinas</span>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Cliente</th>
                                <th>Monto</th>
                                <th>Interés</th>
                                <th>Frecuencia</th>
                                <th>Cuotas</th>
                                <th>Saldo</th>
                                <th>Progreso</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${data.length === 0 ? `
                                <tr><td colspan="9" class="empty-state">No hay cartulinas registradas</td></tr>
                            ` : data.map(c => `
                                <tr>
                                    <td><strong>${Utils.escapeHtml(c.cliente_nombre)}</strong></td>
                                    <td>${Utils.formatMoney(c.monto_inicial)}</td>
                                    <td>${c.interes_porcentaje}%</td>
                                    <td>${Utils.capitalize(c.frecuencia)}</td>
                                    <td>
                                        <span class="badge badge-active">${c.cuotas_pagadas || 0}/${c.num_cuotas || '-'}</span>
                                        ${c.cuotas_atrasadas > 0 ? 
                                            `<span class="badge" style="background:#FFEBEE;color:#D32F2F">${c.cuotas_atrasadas} atrasadas</span>` 
                                            : ''}
                                    </td>
                                    <td><strong>${Utils.formatMoney(c.saldo_actual)}</strong></td>
                                    <td>
                                        <div class="progress-bar" style="width:80px">
                                            <div class="progress-fill ${c.estado === 'pagada' ? 'complete' : ''}" 
                                                 style="width:${Math.min(c.progreso || 0, 100)}%"></div>
                                        </div>
                                        <small>${c.progreso || 0}%</small>
                                    </td>
                                    <td>${Utils.statusBadge(c.estado)}</td>
                                    <td>
                                        <button class="btn btn-sm btn-outline" 
                                            onclick="window.location.hash='loan-cards/detail?id=${c.id}'">Ver</button>
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
                ${this.renderPagination(pag)}
            </div>
            
            <!-- Modal crear -->
            <div class="modal-overlay" id="card-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h2>Nueva Cartulina</h2>
                        <button class="modal-close" onclick="LoanCards.closeModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <form id="card-form">
                            <div class="form-group">
                                <label>Cliente</label>
                                <select class="form-select" id="card-cliente" required></select>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>Monto inicial ($)</label>
                                    <input type="number" class="form-input" id="card-monto" required min="1" oninput="LoanCards.calcularPreview()">
                                </div>
                                <div class="form-group">
                                    <label>Interés (%)</label>
                                    <input type="number" class="form-input" id="card-interes" required min="0" step="0.1" value="10" oninput="LoanCards.calcularPreview()">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>Frecuencia</label>
                                    <select class="form-select" id="card-frecuencia" onchange="LoanCards.ajustarCuotasDefault()">
                                        <option value="diario">Diario</option>
                                        <option value="semanal">Semanal</option>
                                        <option value="quincenal">Quincenal</option>
                                        <option value="mensual">Mensual</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Número de cuotas</label>
                                    <input type="number" class="form-input" id="card-cuotas" required min="1" max="365" value="30" oninput="LoanCards.calcularPreview()">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>Fecha de inicio</label>
                                    <input type="date" class="form-input" id="card-fecha" value="${new Date().toISOString().split('T')[0]}" oninput="LoanCards.calcularPreview()">
                                </div>
                            </div>
                            
                            <!-- Preview de cálculo -->
                            <div id="card-preview" style="background:var(--green-pale);border-radius:var(--radius-md);padding:var(--spacing-md);margin-top:var(--spacing-md)">
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--spacing-sm);font-size:var(--font-size-sm)">
                                    <div><strong>Total a pagar:</strong> <span id="preview-total">$0</span></div>
                                    <div><strong>Valor por cuota:</strong> <span id="preview-cuota">$0</span></div>
                                    <div><strong>Inicio:</strong> <span id="preview-inicio">-</span></div>
                                    <div><strong>Fin estimado:</strong> <span id="preview-fin">-</span></div>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" onclick="LoanCards.closeModal()">Cancelar</button>
                        <button class="btn btn-primary" onclick="LoanCards.save()">Crear Cartulina</button>
                    </div>
                </div>
            </div>
        `;
        
        const filterEl = document.getElementById('filter-estado');
        if (filterEl) {
            filterEl.onchange = (e) => {
                this.filterEstado = e.target.value;
                this.currentPage = 1;
                this.render(container);
            };
        }
    },
    
    renderPagination(pag) {
        if (pag.totalPages <= 1) return '';
        let html = '<div class="pagination">';
        html += `<button ${pag.page <= 1 ? 'disabled' : ''} onclick="LoanCards.goPage(${pag.page - 1})">‹</button>`;
        for (let i = 1; i <= pag.totalPages; i++) {
            html += `<button class="${i === pag.page ? 'active' : ''}" onclick="LoanCards.goPage(${i})">${i}</button>`;
        }
        html += `<button ${pag.page >= pag.totalPages ? 'disabled' : ''} onclick="LoanCards.goPage(${pag.page + 1})">›</button>`;
        html += '</div>';
        return html;
    },
    
    goPage(page) {
        this.currentPage = page;
        this.render(document.getElementById('page-content'));
    },
    
    /**
     * Ajustar número de cuotas predeterminado según frecuencia
     */
    ajustarCuotasDefault() {
        const frec = document.getElementById('card-frecuencia').value;
        const defaults = { diario: 30, semanal: 4, quincenal: 2, mensual: 1 };
        document.getElementById('card-cuotas').value = defaults[frec] || 30;
        this.calcularPreview();
    },
    
    /**
     * Calcular y mostrar preview en tiempo real
     */
    calcularPreview() {
        const monto = parseFloat(document.getElementById('card-monto').value) || 0;
        const interes = parseFloat(document.getElementById('card-interes').value) || 0;
        const cuotas = parseInt(document.getElementById('card-cuotas').value) || 1;
        const frec = document.getElementById('card-frecuencia').value;
        const fechaInicio = document.getElementById('card-fecha').value;
        
        if (monto <= 0 || cuotas <= 0) return;
        
        const total = monto + (monto * interes / 100);
        const porCuota = total / cuotas;
        
        document.getElementById('preview-total').textContent = Utils.formatMoney(total);
        document.getElementById('preview-cuota').textContent = Utils.formatMoney(porCuota);
        document.getElementById('preview-inicio').textContent = fechaInicio ? Utils.formatDate(fechaInicio) : '-';
        
        // Calcular fecha fin estimada
        if (fechaInicio) {
            const fecha = new Date(fechaInicio + 'T12:00:00');
            let diasRestantes = cuotas;
            let saltos = { diario: 1, semanal: 7, quincenal: 15, mensual: 30 };
            let paso = saltos[frec] || 1;
            
            while (diasRestantes > 1) {
                fecha.setDate(fecha.getDate() + paso);
                if (frec === 'diario' && fecha.getDay() === 0) fecha.setDate(fecha.getDate() + 1);
                diasRestantes--;
            }
            
            document.getElementById('preview-fin').textContent = Utils.formatDate(fecha.toISOString().split('T')[0]);
        }
    },
    
    async showCreateModal() {
        const user = Utils.getUserFromToken();
        let clients = [];
        
        if (user && user.rol === 'collector') {
            const res = await API.getClientsByCollector(user.sub);
            clients = res.data || [];
        } else {
            const res = await API.getClients('?status=activo');
            clients = res.data || [];
        }
        
        const sel = document.getElementById('card-cliente');
        sel.innerHTML = '<option value="">Seleccionar cliente...</option>' +
            clients.map(cl => `<option value="${cl.id}">${Utils.escapeHtml(cl.nombre)}</option>`).join('');
        
        document.getElementById('card-monto').value = '';
        document.getElementById('card-interes').value = '10';
        document.getElementById('card-frecuencia').value = 'diario';
        document.getElementById('card-cuotas').value = '30';
        document.getElementById('card-fecha').value = new Date().toISOString().split('T')[0];
        document.getElementById('card-modal').classList.add('active');
        
        // Mostrar preview inicial
        this.calcularPreview();
    },
    
    closeModal() {
        document.getElementById('card-modal').classList.remove('active');
    },
    
    async save() {
        const data = {
            cliente_id: document.getElementById('card-cliente').value,
            monto_inicial: parseFloat(document.getElementById('card-monto').value),
            interes_porcentaje: parseFloat(document.getElementById('card-interes').value),
            frecuencia: document.getElementById('card-frecuencia').value,
            num_cuotas: parseInt(document.getElementById('card-cuotas').value) || 30,
            fecha_inicio: document.getElementById('card-fecha').value
        };
        
        if (!data.cliente_id) { Utils.showToast('Seleccione un cliente', 'error'); return; }
        if (!data.monto_inicial || data.monto_inicial <= 0) { Utils.showToast('Ingrese un monto válido', 'error'); return; }
        if (data.num_cuotas < 1) { Utils.showToast('Ingrese al menos 1 cuota', 'error'); return; }
        
        try {
            const res = await API.createLoanCard(data);
            Utils.showToast('Cartulina creada - ' + res.data.num_cuotas + ' cuotas de ' + Utils.formatMoney(res.data.monto_por_cuota));
            this.closeModal();
            this.render(document.getElementById('page-content'));
        } catch (error) {
            Utils.showToast(error.message, 'error');
        }
    },
    
    /**
     * Calcular monto según cuotas seleccionadas
     */
    calcularPago() {
        const select = document.getElementById('payment-cuotas-count');
        const montoInput = document.getElementById('payment-monto');
        const info = document.getElementById('payment-info');
        const cuotasElegidas = parseInt(select.value);
        
        if (cuotasElegidas === 0) {
            montoInput.readOnly = false;
            info.textContent = '✏️ Monto personalizado';
            return;
        }
        
        const cuotaValor = parseFloat(montoInput.dataset.cuotaValor) || 0;
        const total = cuotaValor * cuotasElegidas;
        montoInput.value = Math.round(total);
        montoInput.readOnly = true;
        info.textContent = Utils.formatMoney(cuotaValor) + ' × ' + cuotasElegidas + ' cuotas = ' + Utils.formatMoney(total);
    },
    
    /**
     * Sincronizar el select cuando el usuario edita el monto manualmente
     */
    sincronizarCuotasSelect() {
        const select = document.getElementById('payment-cuotas-count');
        select.value = '0'; // Cambiar a "Personalizado"
        document.getElementById('payment-info').textContent = 'Monto personalizado';
    },

    async renderDetail(container) {
        const params = new URLSearchParams(window.location.hash.split('?')[1]);
        const id = params.get('id');
        if (!id) { window.location.hash = 'loan-cards'; return; }
        
        const res = await API.getLoanCard(id);
        const card = res.data;
        
        container.innerHTML = `
            <div class="page-header">
                <div>
                    <h1>Cartulina #${card.id.substring(0,8)}</h1>
                    <p class="page-subtitle">Cliente: ${Utils.escapeHtml(card.cliente_nombre)}</p>
                </div>
                <button class="btn btn-outline" onclick="window.location.hash='loan-cards'">← Volver</button>
            </div>
            
            <div class="metrics-grid">
                <div class="metric-card">
                    <div class="metric-icon">💰</div>
                    <div class="metric-value">${Utils.formatMoney(card.monto_inicial)}</div>
                    <div class="metric-label">Monto Inicial</div>
                </div>
                <div class="metric-card">
                    <div class="metric-icon">📊</div>
                    <div class="metric-value">${card.interes_porcentaje}%</div>
                    <div class="metric-label">Interés</div>
                </div>
                <div class="metric-card gold">
                    <div class="metric-icon">✅</div>
                    <div class="metric-value">${Utils.formatMoney(card.total_pagado)}</div>
                    <div class="metric-label">Total Pagado</div>
                </div>
                <div class="metric-card">
                    <div class="metric-icon">📅</div>
                    <div class="metric-value" style="font-size:var(--font-size-lg)">${card.abonos.length}/${card.num_cuotas || '?'}</div>
                    <div class="metric-label">Cuotas Pagadas</div>
                </div>
                <div class="metric-card ${card.estado === 'activa' ? 'danger' : ''}">
                    <div class="metric-icon">📌</div>
                    <div class="metric-value">${Utils.formatMoney(card.saldo_actual)}</div>
                    <div class="metric-label">Saldo Actual</div>
                </div>
            </div>
            
            <div style="text-align:center;margin-bottom:var(--spacing-lg)">
                <div class="progress-bar" style="max-width:400px;margin:0 auto;height:12px">
                    <div class="progress-fill ${card.estado === 'pagada' ? 'complete' : ''}" 
                         style="width:${Math.min(card.progreso, 100)}%"></div>
                </div>
                <p style="margin-top:8px;color:var(--gray-500)">
                    ${card.progreso}% completado · ${Utils.statusBadge(card.estado)}
                    · ${Utils.capitalize(card.frecuencia)} · ${Utils.formatDate(card.fecha_inicio)}
                </p>
            </div>
            
            ${card.estado === 'activa' ? `
                <div class="detail-card">
                    <div class="detail-header"><h3>💰 Registrar Abono</h3></div>
                    <div class="detail-body">
                        <form id="payment-form" style="display:flex;gap:var(--spacing-md);flex-wrap:wrap;align-items:end">
                            <div class="form-group" style="flex:1;min-width:140px">
                                <label>¿Cuántas cuotas paga?</label>
                                <select class="form-select" id="payment-cuotas-count" onchange="LoanCards.calcularPago()">
                                    <option value="1">1 cuota</option>
                                    <option value="2">2 cuotas</option>
                                    <option value="3">3 cuotas</option>
                                    <option value="4">4 cuotas</option>
                                    <option value="5">5 cuotas</option>
                                    <option value="10">10 cuotas</option>
                                    <option value="0">Personalizado</option>
                                </select>
                            </div>
                            <div class="form-group" style="flex:2;min-width:180px">
                                <label>Monto a pagar</label>
                                <input type="number" class="form-input" id="payment-monto" required min="1" 
                                       data-cuota-valor="${Math.round(card.monto_por_cuota)}"
                                       value="${Math.round(card.monto_por_cuota)}"
                                       onchange="LoanCards.sincronizarCuotasSelect()">
                                <small style="color:var(--gray-500)" id="payment-info">
                                    ${Utils.formatMoney(card.monto_por_cuota)} = 1 cuota
                                </small>
                            </div>
                            <div class="form-group" style="flex:1;min-width:130px">
                                <label>Fecha</label>
                                <input type="date" class="form-input" id="payment-fecha" 
                                       value="${new Date().toISOString().split('T')[0]}">
                            </div>
                            <div class="form-group" style="flex:1;min-width:100px">
                                <label>Hora</label>
                                <input type="time" class="form-input" id="payment-hora" 
                                       value="${new Date().toTimeString().split(' ')[0].substring(0,5)}">
                            </div>
                            <button type="button" class="btn btn-gold" onclick="Payments.quickPay('${id}')" style="align-self:end">
                                💰 Pagar
                            </button>
                        </form>
                    </div>
                </div>
            ` : ''}
            
            <div class="detail-card">
                <div class="detail-header"><h3>Historial de Abonos (${card.abonos.length})</h3></div>
                <div class="detail-body">
                    ${card.abonos.length === 0 ? `
                        <div class="empty-state"><p>No hay abonos registrados</p></div>
                    ` : `
                        <div class="table-responsive">
                            <table>
                                <thead><tr>
                                    <th>Fecha</th><th>Hora</th><th>Monto</th>
                                    <th>Saldo Antes</th><th>Saldo Después</th><th>Cobrador</th>
                                </tr></thead>
                                <tbody>
                                    ${card.abonos.map(a => `
                                        <tr>
                                            <td>${Utils.formatDate(a.fecha_pago)}</td>
                                            <td>${a.hora_pago ? a.hora_pago.substring(0,5) : '-'}</td>
                                            <td><strong>${Utils.formatMoney(a.monto)}</strong></td>
                                            <td>${Utils.formatMoney(a.saldo_antes)}</td>
                                            <td>${Utils.formatMoney(a.saldo_despues)}</td>
                                            <td>${Utils.escapeHtml(a.cobrador_nombre || '-')}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    `}
                </div>
            </div>
            
            <!-- Cuotas Virtual (timeline) -->
            <div id="cuotas-section">
                <!-- Se renderiza por CuotasVirtual.render() -->
            </div>
        `;
        
        // Cargar cuotas
        const cuotasSection = document.getElementById('cuotas-section');
        if (cuotasSection) {
            CuotasVirtual.render(cuotasSection, id);
        }
    }
};
