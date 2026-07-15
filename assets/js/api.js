/**
 * LA GÓTICA - API Client
 * Cliente HTTP con JWT, manejo de errores y offline queue
 */

const API = {
    BASE_URL: '/misproyectos/gotagota/api',

    /**
     * Petición HTTP genérica
     */
    async request(method, endpoint, data = null) {
        const url = `${this.BASE_URL}${endpoint}`;
        const headers = { 'Content-Type': 'application/json' };
        
        const token = localStorage.getItem('lagotica_token');
        if (token) {
            headers['Authorization'] = `Bearer ${token}`;
        }
        
        const options = { method, headers };
        
        if (data && (method === 'POST' || method === 'PUT')) {
            options.body = JSON.stringify(data);
        }
        
        try {
            const response = await fetch(url, options);
            const json = await response.json();
            
            if (!response.ok) {
                const error = new Error(json.message || 'Error en la petición');
                error.status = response.status;
                error.data = json;
                
                // Si es 401, redirigir al login
                if (response.status === 401) {
                    localStorage.removeItem('lagotica_token');
                    window.location.hash = '#login';
                    App.render();
                }
                
                throw error;
            }
            
            return json;
            
        } catch (error) {
            if (error.status) throw error;
            
            // Error de conexión - intentar offline
            if (!navigator.onLine) {
                const offlineError = new Error('Sin conexión a internet');
                offlineError.offline = true;
                throw offlineError;
            }
            
            throw new Error('Error de conexión con el servidor');
        }
    },

    /**
     * GET
     */
    get(endpoint) {
        return this.request('GET', endpoint);
    },

    /**
     * POST
     */
    post(endpoint, data) {
        return this.request('POST', endpoint, data);
    },

    /**
     * PUT
     */
    put(endpoint, data) {
        return this.request('PUT', endpoint, data);
    },

    /**
     * DELETE
     */
    delete(endpoint) {
        return this.request('DELETE', endpoint);
    },

    // ============================================================
    // Endpoints específicos
    // ============================================================
    
    // Auth
    login(email, password) {
        return this.post('/auth/login', { email, password });
    },
    logout() {
        return this.post('/auth/logout');
    },
    getMe() {
        return this.get('/auth/me');
    },

    // Collectors
    getCollectors(params = '') {
        return this.get(`/collectors${params}`);
    },
    getCollector(id) {
        return this.get(`/collectors/${id}`);
    },
    createCollector(data) {
        return this.post('/collectors', data);
    },
    updateCollector(id, data) {
        return this.put(`/collectors/${id}`, data);
    },
    deleteCollector(id) {
        return this.delete(`/collectors/${id}`);
    },

    // Clients
    getClients(params = '') {
        return this.get(`/clients${params}`);
    },
    getClient(id) {
        return this.get(`/clients/${id}`);
    },
    createClient(data) {
        return this.post('/clients', data);
    },
    updateClient(id, data) {
        return this.put(`/clients/${id}`, data);
    },
    deleteClient(id) {
        return this.delete(`/clients/${id}`);
    },
    getClientsByCollector(collectorId, params = '') {
        return this.get(`/clients/by-collector/${collectorId}${params}`);
    },

    // Loan Cards
    getLoanCards(params = '') {
        return this.get(`/loan-cards${params}`);
    },
    getLoanCard(id) {
        return this.get(`/loan-cards/${id}`);
    },
    createLoanCard(data) {
        return this.post('/loan-cards', data);
    },
    updateLoanCard(id, data) {
        return this.put(`/loan-cards/${id}`, data);
    },
    deactivateLoanCard(id) {
        return this.put(`/loan-cards/${id}/deactivate`);
    },

    // Payments
    getPayments(cardId) {
        return this.get(`/payments/${cardId}`);
    },
    createPayment(data) {
        return this.post('/payments', data);
    },
    syncPayments(data) {
        return this.post('/payments/sync', data);
    },

    // Cuotas
    getCuotas(cardId) {
        return this.get(`/loan-cards/${cardId}/cuotas`);
    },
    payCuota(cuotaId) {
        return this.post('/payments/pay-cuota', { cuota_id: cuotaId });
    },
    payAtrasadas(cartulinaId) {
        return this.post('/payments/pay-atrasadas', { cartulina_id: cartulinaId });
    },

    // Reports
    getDashboard() {
        return this.get('/reports/dashboard');
    },
    getReportCollector(id, params = '') {
        return this.get(`/reports/collector/${id}${params}`);
    },
    getReportClient(id) {
        return this.get(`/reports/client/${id}`);
    },
    getGeneralReports(params = '') {
        return this.get(`/reports/general${params}`);
    }
};
