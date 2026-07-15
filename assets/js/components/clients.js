/**
 * LA GÓTICA - Clients Component
 * Gestión de clientes (admin y cobrador)
 */

const Clients = {
    currentPage: 1,
    searchTerm: '',
    filterCollector: '',
    
    async render(container) {
        const user = Utils.getUserFromToken();
        const params = new URLSearchParams();
        if (this.searchTerm) params.set('search', this.searchTerm);
        if (this.filterCollector) params.set('cobrador_id', this.filterCollector);
        params.set('page', this.currentPage);
        
        const res = await API.getClients('?' + params.toString());
        const data = res.data;
        const pag = res.pagination;
        
        // Obtener cobradores para el filtro
        let collectors = [];
        if (user && user.rol === 'admin') {
            const colRes = await API.getCollectors();
            collectors = colRes.data || [];
        }
        
        container.innerHTML = `
            <div class="page-header">
                <div>
                    <h1>Clientes</h1>
                    <p class="page-subtitle">Gestión de clientes del sistema</p>
                </div>
                <button class="btn btn-gold" onclick="Clients.showCreateModal()">+ Nuevo Cliente</button>
            </div>
            
            <div class="table-container">
                <div class="table-header">
                    <div class="table-search">
                        <input type="text" placeholder="Buscar cliente..." id="search-clients"
                               value="${Utils.escapeHtml(this.searchTerm)}">
                        ${user && user.rol === 'admin' ? `
                            <select id="filter-collector" class="form-select" style="width:auto;padding:0.5rem">
                                <option value="">Todos los cobradores</option>
                                ${collectors.map(c => `
                                    <option value="${c.id}" ${this.filterCollector === c.id ? 'selected' : ''}>
                                        ${Utils.escapeHtml(c.nombre)}
                                    </option>
                                `).join('')}
                            </select>
                        ` : ''}
                    </div>
                    <span class="sync-indicator">Total: ${pag.total} clientes</span>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Identificación</th>
                                <th>Teléfono</th>
                                ${user && user.rol === 'admin' ? '<th>Cobrador</th>' : ''}
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${data.length === 0 ? `
                                <tr><td colspan="6" class="empty-state">No hay clientes registrados</td></tr>
                            ` : data.map(cl => `
                                <tr>
                                    <td><strong>${Utils.escapeHtml(cl.nombre)}</strong></td>
                                    <td>${Utils.escapeHtml(cl.identificacion || '-')}</td>
                                    <td>${Utils.escapeHtml(cl.telefono || '-')}</td>
                                    ${user && user.rol === 'admin' ? `<td>${Utils.escapeHtml(cl.cobrador_nombre || '-')}</td>` : ''}
                                    <td>${Utils.statusBadge(cl.activo ? 'activo' : 'inactivo')}</td>
                                    <td>
                                        <div class="table-actions">
                                            <button class="btn btn-sm btn-outline" 
                                                onclick="Clients.showDetail('${cl.id}')">Ver</button>
                                            <button class="btn btn-sm btn-primary" 
                                                onclick="Clients.showEditModal('${cl.id}')">Editar</button>
                                        </div>
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
                ${this.renderPagination(pag)}
            </div>
            
            <!-- Modal -->
            <div class="modal-overlay" id="client-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h2 id="client-modal-title">Nuevo Cliente</h2>
                        <button class="modal-close" onclick="Clients.closeModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <form id="client-form">
                            <input type="hidden" id="client-id">
                            <div class="form-group">
                                <label>Nombre completo</label>
                                <input type="text" class="form-input" id="client-nombre" required>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>Identificación *</label>
                                    <input type="number" class="form-input" id="client-identificacion" required min="1" step="1" oninput="this.value=this.value.replace(/[^0-9]/g,'')">
                                </div>
                                <div class="form-group">
                                    <label>Teléfono</label>
                                    <input type="text" class="form-input" id="client-telefono">
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Dirección</label>
                                <input type="text" class="form-input" id="client-direccion">
                            </div>
                            ${user && user.rol === 'admin' ? `
                                <div class="form-group">
                                    <label>Cobrador asignado</label>
                                    <select class="form-select" id="client-cobrador">
                                        <option value="">Seleccionar cobrador...</option>
                                        ${collectors.map(c => `
                                            <option value="${c.id}">${Utils.escapeHtml(c.nombre)}</option>
                                        `).join('')}
                                    </select>
                                </div>
                            ` : ''}
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" onclick="Clients.closeModal()">Cancelar</button>
                        <button class="btn btn-primary" onclick="Clients.save()">Guardar</button>
                    </div>
                </div>
            </div>
        `;
        
        document.getElementById('search-clients').oninput = Utils.debounce(e => {
            this.searchTerm = e.target.value;
            this.currentPage = 1;
            this.render(container);
        });
        
        const filterEl = document.getElementById('filter-collector');
        if (filterEl) {
            filterEl.onchange = (e) => {
                this.filterCollector = e.target.value;
                this.currentPage = 1;
                this.render(container);
            };
        }
    },
    
    renderPagination(pag) {
        if (pag.totalPages <= 1) return '';
        let html = '<div class="pagination">';
        html += `<button ${pag.page <= 1 ? 'disabled' : ''} onclick="Clients.goPage(${pag.page - 1})">‹</button>`;
        for (let i = 1; i <= pag.totalPages; i++) {
            html += `<button class="${i === pag.page ? 'active' : ''}" onclick="Clients.goPage(${i})">${i}</button>`;
        }
        html += `<button ${pag.page >= pag.totalPages ? 'disabled' : ''} onclick="Clients.goPage(${pag.page + 1})">›</button>`;
        html += '</div>';
        return html;
    },
    
    goPage(page) {
        this.currentPage = page;
        this.render(document.getElementById('page-content'));
    },
    
    showCreateModal() {
        document.getElementById('client-modal-title').textContent = 'Nuevo Cliente';
        document.getElementById('client-id').value = '';
        ['nombre','identificacion','telefono','direccion'].forEach(f => 
            document.getElementById(`client-${f}`).value = '');
        const sel = document.getElementById('client-cobrador');
        if (sel) sel.value = '';
        document.getElementById('client-modal').classList.add('active');
    },
    
    async showEditModal(id) {
        const res = await API.getClient(id);
        const cl = res.data;
        document.getElementById('client-modal-title').textContent = 'Editar Cliente';
        document.getElementById('client-id').value = id;
        document.getElementById('client-nombre').value = cl.nombre;
        document.getElementById('client-identificacion').value = cl.identificacion || '';
        document.getElementById('client-telefono').value = cl.telefono || '';
        document.getElementById('client-direccion').value = cl.direccion || '';
        const sel = document.getElementById('client-cobrador');
        if (sel) sel.value = cl.cobrador_id;
        document.getElementById('client-modal').classList.add('active');
    },
    
    closeModal() {
        document.getElementById('client-modal').classList.remove('active');
    },
    
    async save() {
        const id = document.getElementById('client-id').value;
        const data = {
            nombre: document.getElementById('client-nombre').value.trim(),
            identificacion: document.getElementById('client-identificacion').value.trim(),
            telefono: document.getElementById('client-telefono').value.trim(),
            direccion: document.getElementById('client-direccion').value.trim()
        };
        
        if (!data.identificacion || !/^[0-9]+$/.test(data.identificacion)) {
            Utils.showToast('La identificación es obligatoria y solo números', 'error');
            return;
        }
        
        const user = Utils.getUserFromToken();
        const sel = document.getElementById('client-cobrador');
        if (sel) data.cobrador_id = sel.value;
        else if (user) data.cobrador_id = user.sub;
        
        if (!data.cobrador_id) { Utils.showToast('Seleccione un cobrador', 'error'); return; }
        
        try {
            if (id) {
                await API.updateClient(id, data);
                Utils.showToast('Cliente actualizado');
            } else {
                await API.createClient(data);
                Utils.showToast('Cliente creado');
            }
            this.closeModal();
            this.render(document.getElementById('page-content'));
        } catch (error) {
            Utils.showToast(error.message, 'error');
        }
    },
    
    showDetail(id) {
        window.location.hash = `clients/detail?id=${id}`;
    },
    
    async renderDetail(container) {
        const params = new URLSearchParams(window.location.hash.split('?')[1]);
        const id = params.get('id');
        if (!id) { window.location.hash = 'clients'; return; }
        
        const res = await API.getClient(id);
        const cl = res.data;
        
        container.innerHTML = `
            <div class="page-header">
                <div>
                    <h1>${Utils.escapeHtml(cl.nombre)}</h1>
                    <p class="page-subtitle">Detalle del cliente</p>
                </div>
                <button class="btn btn-outline" onclick="window.location.hash='clients'">← Volver</button>
            </div>
            
            <div class="detail-card">
                <div class="detail-header">
                    <h3>Información General</h3>
                    ${Utils.statusBadge(cl.activo ? 'activo' : 'inactivo')}
                </div>
                <div class="detail-body">
                    <div class="detail-grid">
                        <div class="detail-item"><label>Identificación</label><span>${Utils.escapeHtml(cl.identificacion || '-')}</span></div>
                        <div class="detail-item"><label>Teléfono</label><span>${Utils.escapeHtml(cl.telefono || '-')}</span></div>
                        <div class="detail-item"><label>Dirección</label><span>${Utils.escapeHtml(cl.direccion || '-')}</span></div>
                        <div class="detail-item"><label>Cobrador</label><span>${Utils.escapeHtml(cl.cobrador_nombre || '-')}</span></div>
                    </div>
                </div>
            </div>
            
            <div class="metrics-grid">
                <div class="metric-card">
                    <div class="metric-icon">💳</div>
                    <div class="metric-value">${cl.resumen.total_cartulinas}</div>
                    <div class="metric-label">Total Cartulinas</div>
                </div>
                <div class="metric-card gold">
                    <div class="metric-icon">💰</div>
                    <div class="metric-value">${Utils.formatMoney(cl.resumen.total_prestado)}</div>
                    <div class="metric-label">Total Prestado</div>
                </div>
                <div class="metric-card">
                    <div class="metric-icon">✅</div>
                    <div class="metric-value">${Utils.formatMoney(cl.resumen.total_pagado)}</div>
                    <div class="metric-label">Total Pagado</div>
                </div>
                <div class="metric-card ${cl.resumen.saldo_pendiente > 0 ? 'danger' : ''}">
                    <div class="metric-icon">📌</div>
                    <div class="metric-value">${Utils.formatMoney(cl.resumen.saldo_pendiente)}</div>
                    <div class="metric-label">Saldo Pendiente</div>
                </div>
            </div>
            
            <div class="detail-card">
                <div class="detail-header"><h3>Cartulinas</h3></div>
                <div class="detail-body">
                    ${cl.cartulinas.length === 0 ? `
                        <div class="empty-state"><p>Este cliente no tiene cartulinas</p></div>
                    ` : `
                        <div class="table-responsive">
                            <table>
                                <thead><tr>
                                    <th>Monto</th><th>Interés</th><th>Frecuencia</th>
                                    <th>Saldo</th><th>Estado</th><th>Acciones</th>
                                </tr></thead>
                                <tbody>
                                    ${cl.cartulinas.map(c => `
                                        <tr>
                                            <td>${Utils.formatMoney(c.monto_inicial)}</td>
                                            <td>${c.interes_porcentaje}%</td>
                                            <td>${Utils.capitalize(c.frecuencia)}</td>
                                            <td><strong>${Utils.formatMoney(c.saldo_actual)}</strong></td>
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
                    `}
                </div>
            </div>
        `;
    }
};
