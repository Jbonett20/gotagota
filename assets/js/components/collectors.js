/**
 * LA GÓTICA - Collectors Component
 * Gestión de cobradores (solo admin)
 */

const Collectors = {
    currentPage: 1,
    searchTerm: '',
    
    async render(container) {
        const params = new URLSearchParams();
        if (this.searchTerm) params.set('search', this.searchTerm);
        params.set('page', this.currentPage);
        
        const res = await API.getCollectors('?' + params.toString());
        const data = res.data;
        const pag = res.pagination;
        
        container.innerHTML = `
            <div class="page-header">
                <div>
                    <h1>Cobradores</h1>
                    <p class="page-subtitle">Gestión de cobradores del sistema</p>
                </div>
                <button class="btn btn-gold" onclick="Collectors.showCreateModal()">+ Nuevo Cobrador</button>
            </div>
            
            <div class="table-container">
                <div class="table-header">
                    <div class="table-search">
                        <input type="text" placeholder="Buscar cobrador..." id="search-collectors"
                               value="${Utils.escapeHtml(this.searchTerm)}">
                    </div>
                    <span class="sync-indicator">Total: ${pag.total} cobradores</span>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Email</th>
                                <th>Teléfono</th>
                                <th>Clientes</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${data.length === 0 ? `
                                <tr><td colspan="6" class="empty-state">No hay cobradores registrados</td></tr>
                            ` : data.map(c => `
                                <tr>
                                    <td><strong>${Utils.escapeHtml(c.nombre)}</strong></td>
                                    <td>${Utils.escapeHtml(c.email)}</td>
                                    <td>${Utils.escapeHtml(c.telefono || '-')}</td>
                                    <td>${c.total_clientes || 0}</td>
                                    <td>${Utils.statusBadge(c.activo ? 'activo' : 'inactivo')}</td>
                                    <td>
                                        <div class="table-actions">
                                            <button class="btn btn-sm btn-outline" 
                                                onclick="Collectors.showDetail('${c.id}')">Ver</button>
                                            <button class="btn btn-sm btn-primary" 
                                                onclick="Collectors.showEditModal('${c.id}')">Editar</button>
                                            ${c.activo ? `
                                                <button class="btn btn-sm btn-danger" 
                                                    onclick="Collectors.confirmDeactivate('${c.id}')">Desactivar</button>
                                            ` : ''}
                                        </div>
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
                ${this.renderPagination(pag)}
            </div>
            
            <!-- Modal para crear/editar -->
            <div class="modal-overlay" id="collector-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h2 id="collector-modal-title">Nuevo Cobrador</h2>
                        <button class="modal-close" onclick="Collectors.closeModal()">&times;</button>
                    </div>
                    <div class="modal-body">
                        <form id="collector-form">
                            <input type="hidden" id="collector-id">
                            <div class="form-group">
                                <label>Nombre completo</label>
                                <input type="text" class="form-input" id="collector-nombre" required minlength="3">
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>Email</label>
                                    <input type="email" class="form-input" id="collector-email" required>
                                </div>
                                <div class="form-group">
                                    <label>Teléfono</label>
                                    <input type="text" class="form-input" id="collector-telefono" maxlength="20">
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Dirección</label>
                                <input type="text" class="form-input" id="collector-direccion">
                            </div>
                            <div class="form-group" id="password-group">
                                <label>Contraseña</label>
                                <input type="password" class="form-input" id="collector-password" minlength="6">
                                <small style="color:var(--gray-500)">Mínimo 6 caracteres</small>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" onclick="Collectors.closeModal()">Cancelar</button>
                        <button class="btn btn-primary" onclick="Collectors.save()">Guardar</button>
                    </div>
                </div>
            </div>
        `;
        
        // Búsqueda con debounce
        document.getElementById('search-collectors').oninput = Utils.debounce(e => {
            this.searchTerm = e.target.value;
            this.currentPage = 1;
            this.render(container);
        });
    },
    
    renderPagination(pag) {
        if (pag.totalPages <= 1) return '';
        let html = '<div class="pagination">';
        html += `<button ${pag.page <= 1 ? 'disabled' : ''} onclick="Collectors.goPage(${pag.page - 1})">‹</button>`;
        for (let i = 1; i <= pag.totalPages; i++) {
            html += `<button class="${i === pag.page ? 'active' : ''}" onclick="Collectors.goPage(${i})">${i}</button>`;
        }
        html += `<button ${pag.page >= pag.totalPages ? 'disabled' : ''} onclick="Collectors.goPage(${pag.page + 1})">›</button>`;
        html += '</div>';
        return html;
    },
    
    goPage(page) {
        this.currentPage = page;
        const container = document.getElementById('page-content');
        this.render(container);
    },
    
    showCreateModal() {
        document.getElementById('collector-modal-title').textContent = 'Nuevo Cobrador';
        document.getElementById('collector-id').value = '';
        document.getElementById('collector-nombre').value = '';
        document.getElementById('collector-email').value = '';
        document.getElementById('collector-telefono').value = '';
        document.getElementById('collector-direccion').value = '';
        document.getElementById('collector-password').value = '';
        document.getElementById('collector-password').required = true;
        document.getElementById('password-group').style.display = 'block';
        document.getElementById('collector-modal').classList.add('active');
    },
    
    async showEditModal(id) {
        document.getElementById('collector-modal-title').textContent = 'Editar Cobrador';
        document.getElementById('collector-id').value = id;
        document.getElementById('collector-password').required = false;
        document.getElementById('password-group').style.display = 'none';
        
        try {
            const res = await API.getCollector(id);
            const c = res.data;
            document.getElementById('collector-nombre').value = c.nombre;
            document.getElementById('collector-email').value = c.email;
            document.getElementById('collector-telefono').value = c.telefono || '';
            document.getElementById('collector-direccion').value = c.direccion || '';
            document.getElementById('collector-modal').classList.add('active');
        } catch (error) {
            Utils.showToast(error.message, 'error');
        }
    },
    
    closeModal() {
        document.getElementById('collector-modal').classList.remove('active');
    },
    
    async save() {
        const id = document.getElementById('collector-id').value;
        const data = {
            nombre: document.getElementById('collector-nombre').value.trim(),
            email: document.getElementById('collector-email').value.trim(),
            telefono: document.getElementById('collector-telefono').value.trim(),
            direccion: document.getElementById('collector-direccion').value.trim()
        };
        
        const password = document.getElementById('collector-password').value;
        if (password) data.password = password;
        
        try {
            if (id) {
                await API.updateCollector(id, data);
                Utils.showToast('Cobrador actualizado');
            } else {
                data.password = password;
                if (!data.password) { Utils.showToast('La contraseña es obligatoria', 'error'); return; }
                await API.createCollector(data);
                Utils.showToast('Cobrador creado');
            }
            this.closeModal();
            this.render(document.getElementById('page-content'));
        } catch (error) {
            Utils.showToast(error.message, 'error');
        }
    },
    
    async confirmDeactivate(id) {
        const confirmed = await Utils.confirm('¿Desactivar este cobrador?');
        if (!confirmed) return;
        try {
            await API.deleteCollector(id);
            Utils.showToast('Cobrador desactivado');
            this.render(document.getElementById('page-content'));
        } catch (error) {
            Utils.showToast(error.message, 'error');
        }
    },
    
    async showDetail(id) {
        window.location.hash = `collectors/detail?id=${id}`;
    },
    
    async renderDetail(container) {
        const params = new URLSearchParams(window.location.hash.split('?')[1]);
        const id = params.get('id');
        if (!id) { window.location.hash = 'collectors'; return; }
        
        const res = await API.getCollector(id);
        const c = res.data;
        
        container.innerHTML = `
            <div class="page-header">
                <div>
                    <h1>${Utils.escapeHtml(c.nombre)}</h1>
                    <p class="page-subtitle">Detalle del cobrador</p>
                </div>
                <button class="btn btn-outline" onclick="window.location.hash='collectors'">← Volver</button>
            </div>
            
            <div class="detail-card">
                <div class="detail-header">
                    <h3>Información General</h3>
                    ${Utils.statusBadge(c.activo ? 'activo' : 'inactivo')}
                </div>
                <div class="detail-body">
                    <div class="detail-grid">
                        <div class="detail-item">
                            <label>Email</label>
                            <span>${Utils.escapeHtml(c.email)}</span>
                        </div>
                        <div class="detail-item">
                            <label>Teléfono</label>
                            <span>${Utils.escapeHtml(c.telefono || '-')}</span>
                        </div>
                        <div class="detail-item">
                            <label>Dirección</label>
                            <span>${Utils.escapeHtml(c.direccion || '-')}</span>
                        </div>
                        <div class="detail-item">
                            <label>Registrado</label>
                            <span>${Utils.formatDate(c.created_at)}</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="metrics-grid">
                <div class="metric-card">
                    <div class="metric-icon">📋</div>
                    <div class="metric-value">${c.estadisticas.total_clientes}</div>
                    <div class="metric-label">Clientes Activos</div>
                </div>
                <div class="metric-card gold">
                    <div class="metric-icon">💳</div>
                    <div class="metric-value">${c.estadisticas.cartulinas_activas}</div>
                    <div class="metric-label">Cartulinas Activas</div>
                </div>
                <div class="metric-card">
                    <div class="metric-icon">💰</div>
                    <div class="metric-value">${Utils.formatMoney(c.estadisticas.monto_total_prestado)}</div>
                    <div class="metric-label">Total Prestado</div>
                </div>
                <div class="metric-card gold">
                    <div class="metric-icon">✅</div>
                    <div class="metric-value">${Utils.formatMoney(c.estadisticas.monto_total_recuperado)}</div>
                    <div class="metric-label">Total Recuperado</div>
                </div>
            </div>
        `;
    }
};
