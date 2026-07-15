/**
 * LA GÓTICA - Main Application
 * Router SPA, renderizado de páginas y manejo de estado
 */

const App = {
    currentView: null,
    user: null,
    
    /**
     * Inicializar la aplicación
     */
    async init() {
        // Verificar si hay sesión activa
        const token = localStorage.getItem('lagotica_token');
        
        if (token) {
            try {
                const res = await API.getMe();
                this.user = res.data.user;
            } catch {
                localStorage.removeItem('lagotica_token');
                this.user = null;
            }
        }
        
        this.setupEventListeners();
        this.render();
    },
    
    /**
     * Configurar event listeners globales
     */
    setupEventListeners() {
        // Toggle sidebar en móvil
        document.getElementById('menu-toggle').onclick = () => {
            document.getElementById('sidebar').classList.toggle('mobile-open');
            document.getElementById('sidebar-overlay').classList.toggle('active');
        };
        
        document.getElementById('sidebar-overlay').onclick = () => {
            document.getElementById('sidebar').classList.remove('mobile-open');
            document.getElementById('sidebar-overlay').classList.remove('active');
        };
        
        // Logout
        document.getElementById('logout-btn').onclick = () => this.logout();
        
        // Hash change (SPA routing)
        window.onhashchange = () => this.render();
        
        // Detectar conexión
        window.addEventListener('online', () => this.updateConnectionStatus());
        window.addEventListener('offline', () => this.updateConnectionStatus());
        
        // Login form
        document.getElementById('login-form').onsubmit = (e) => this.handleLogin(e);
    },
    
    /**
     * Renderizar la vista actual según el hash
     */
    async render() {
        const hash = window.location.hash.slice(1) || 'login';
        
        // Mostrar/ocultar pantallas según autenticación
        const isLoggedIn = !!this.user;
        
        const loginScreen = document.getElementById('login-screen');
        const mainApp = document.getElementById('main-app');
        const loadingScreen = document.getElementById('loading-screen');
        
        loadingScreen.classList.add('hidden');
        
        if (isLoggedIn) {
            loginScreen.classList.add('hidden');
            loginScreen.classList.remove('active');
            mainApp.classList.remove('hidden');
            mainApp.classList.add('active');
        } else {
            loginScreen.classList.remove('hidden');
            loginScreen.classList.add('active');
            mainApp.classList.add('hidden');
            mainApp.classList.remove('active');
        }
        
        if (!isLoggedIn) {
            if (hash !== 'login') {
                window.location.hash = 'login';
            }
            return;
        }
        
        // Actualizar UI del usuario
        this.updateUserUI();
        this.updateConnectionStatus();
        
        // Primero actualizar la vista actual, luego renderizar sidebar
        const view = hash.split('?')[0];
        this.currentView = view;
        this.renderSidebar();
        
        const container = document.getElementById('page-content');
        
        try {
            switch (view) {
                case 'dashboard': await Dashboard.render(container); break;
                case 'collectors': await Collectors.render(container); break;
                case 'collectors/detail': await Collectors.renderDetail(container); break;
                case 'clients': await Clients.render(container); break;
                case 'clients/detail': await Clients.renderDetail(container); break;
                case 'loan-cards': await LoanCards.render(container); break;
                case 'loan-cards/detail': await LoanCards.renderDetail(container); break;
                case 'payments': await Payments.render(container); break;
                case 'reports': await Reports.render(container); break;
                default:
                    if (this.user.rol === 'admin') {
                        window.location.hash = 'dashboard';
                    } else {
                        window.location.hash = 'clients';
                    }
            }
        } catch (error) {
            container.innerHTML = `
                <div class="empty-state">
                    <div class="empty-icon">⚠️</div>
                    <h3>Error al cargar</h3>
                    <p>${Utils.escapeHtml(error.message)}</p>
                    <button class="btn btn-primary" onclick="App.render()">Reintentar</button>
                </div>
            `;
        }
    },
    
    /**
     * Manejar login
     */
    async handleLogin(e) {
        e.preventDefault();
        
        const email = document.getElementById('login-email').value.trim();
        const password = document.getElementById('login-password').value;
        const btn = document.getElementById('login-btn');
        const errorEl = document.getElementById('login-error');
        
        errorEl.classList.add('hidden');
        btn.disabled = true;
        btn.textContent = 'Iniciando sesión...';
        
        try {
            const res = await API.login(email, password);
            localStorage.setItem('lagotica_token', res.data.token);
            this.user = res.data.user;
            
            Utils.showToast('Bienvenido, ' + this.user.nombre);
            window.location.hash = this.user.rol === 'admin' ? 'dashboard' : 'clients';
            this.render();
            
        } catch (error) {
            errorEl.textContent = error.message;
            errorEl.classList.remove('hidden');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Iniciar Sesión';
        }
    },
    
    /**
     * Cerrar sesión
     */
    async logout() {
        try {
            await API.logout();
        } catch {}
        
        localStorage.removeItem('lagotica_token');
        this.user = null;
        window.location.hash = 'login';
        this.render();
        Utils.showToast('Sesión cerrada');
    },
    
    /**
     * Actualizar UI del usuario en sidebar
     */
    updateUserUI() {
        if (!this.user) return;
        document.querySelector('.user-name').textContent = this.user.nombre;
        document.querySelector('.user-role').textContent = 
            this.user.rol === 'admin' ? 'Administrador' : 'Cobrador';
    },
    
    /**
     * Actualizar indicador de conexión
     */
    updateConnectionStatus() {
        const dot = document.querySelector('.status-dot');
        const text = document.querySelector('.status-text');
        
        if (navigator.onLine) {
            dot.className = 'status-dot online';
            text.textContent = 'En línea';
        } else {
            dot.className = 'status-dot offline';
            text.textContent = 'Sin conexión';
        }
    },
    
    /**
     * Renderizar menú del sidebar según rol
     */
    renderSidebar() {
        const menu = document.getElementById('sidebar-menu');
        const v = this.currentView || '';
        
        const isActive = (path) => v === path || v.startsWith(path + '/');
        
        if (this.user.rol === 'admin') {
            menu.innerHTML = `
                <li><a href="#dashboard" class="${isActive('dashboard') ? 'active' : ''}">
                    <span class="menu-icon">📊</span> Dashboard
                </a></li>
                <li><a href="#collectors" class="${isActive('collectors') ? 'active' : ''}">
                    <span class="menu-icon">👥</span> Cobradores
                </a></li>
                <li><a href="#clients" class="${isActive('clients') ? 'active' : ''}">
                    <span class="menu-icon">📋</span> Clientes
                </a></li>
                <li><a href="#loan-cards" class="${isActive('loan-cards') ? 'active' : ''}">
                    <span class="menu-icon">💳</span> Cartulinas
                </a></li>
                <li><a href="#reports" class="${isActive('reports') ? 'active' : ''}">
                    <span class="menu-icon">📈</span> Reportes
                </a></li>
            `;
        } else {
            menu.innerHTML = `
                <li><a href="#clients" class="${isActive('clients') ? 'active' : ''}">
                    <span class="menu-icon">📋</span> Mis Clientes
                </a></li>
                <li><a href="#loan-cards" class="${isActive('loan-cards') ? 'active' : ''}">
                    <span class="menu-icon">💳</span> Cartulinas
                </a></li>
            `;
        }
    },
    
    /**
     * Navegar a una vista
     */
    navigate(view, params = {}) {
        const query = new URLSearchParams(params).toString();
        window.location.hash = query ? `${view}?${query}` : view;
    }
};

// Inicializar cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', () => App.init());
