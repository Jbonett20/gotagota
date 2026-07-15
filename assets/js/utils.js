/**
 * LA GÓTICA - Utilidades
 */

const Utils = {
    /**
     * Formatear número como moneda
     */
    formatMoney(amount) {
        return '$ ' + Number(amount).toLocaleString('es-CO', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        });
    },

    /**
     * Formatear fecha
     */
    formatDate(dateStr) {
        if (!dateStr) return '-';
        const d = new Date(dateStr);
        return d.toLocaleDateString('es-CO', {
            year: 'numeric', month: '2-digit', day: '2-digit'
        });
    },

    /**
     * Formatear fecha y hora
     */
    formatDateTime(dateStr) {
        if (!dateStr) return '-';
        const d = new Date(dateStr);
        return d.toLocaleDateString('es-CO', {
            year: 'numeric', month: '2-digit', day: '2-digit',
            hour: '2-digit', minute: '2-digit'
        });
    },

    /**
     * Obtener badge de estado
     */
    statusBadge(estado) {
        const map = {
            'activa': 'badge-activa',
            'pagada': 'badge-pagada',
            'inactiva': 'badge-inactiva',
            'activo': 'badge-active',
            'inactivo': 'badge-inactive',
            'synced': 'badge-synced',
            'pending': 'badge-pending'
        };
        const cls = map[estado] || '';
        return `<span class="badge ${cls}">${estado}</span>`;
    },

    /**
     * Generar UUID v4
     */
    generateUUID() {
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
            const r = Math.random() * 16 | 0;
            return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
        });
    },

    /**
     * Escapar HTML (XSS prevention)
     */
    escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    },

    /**
     * Mostrar toast notification
     */
    showToast(message, type = 'success') {
        const container = document.getElementById('toast-container');
        if (!container) {
            const div = document.createElement('div');
            div.id = 'toast-container';
            div.className = 'toast-container';
            document.body.appendChild(div);
        }
        
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.textContent = message;
        document.getElementById('toast-container').appendChild(toast);
        
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(100%)';
            toast.style.transition = 'all 0.3s ease';
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    },

    /**
     * Mostrar confirmación
     */
    async confirm(message, title = '¿Estás seguro?') {
        return new Promise((resolve) => {
            const overlay = document.createElement('div');
            overlay.className = 'confirm-overlay active';
            overlay.innerHTML = `
                <div class="confirm-box">
                    <div class="confirm-icon">⚠️</div>
                    <h3>${this.escapeHtml(title)}</h3>
                    <p>${this.escapeHtml(message)}</p>
                    <div class="confirm-actions">
                        <button class="btn btn-outline" id="confirm-cancel">Cancelar</button>
                        <button class="btn btn-danger" id="confirm-ok">Sí, continuar</button>
                    </div>
                </div>
            `;
            document.body.appendChild(overlay);
            
            overlay.querySelector('#confirm-cancel').onclick = () => {
                overlay.remove();
                resolve(false);
            };
            overlay.querySelector('#confirm-ok').onclick = () => {
                overlay.remove();
                resolve(true);
            };
            overlay.onclick = (e) => {
                if (e.target === overlay) {
                    overlay.remove();
                    resolve(false);
                }
            };
        });
    },

    /**
     * Obtener datos del usuario desde el token JWT
     */
    getUserFromToken() {
        const token = localStorage.getItem('lagotica_token');
        if (!token) return null;
        try {
            const payload = JSON.parse(atob(token.split('.')[1]));
            return payload;
        } catch { return null; }
    },

    /**
     * Detectar conexión a internet
     */
    isOnline() {
        return navigator.onLine;
    },

    /**
     * Cargar script externo dinámicamente
     */
    loadScript(src) {
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = src;
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    },

    /**
     * Debounce para búsquedas
     */
    debounce(fn, delay = 300) {
        let timer;
        return (...args) => {
            clearTimeout(timer);
            timer = setTimeout(() => fn(...args), delay);
        };
    },

    /**
     * Capitalizar texto
     */
    capitalize(str) {
        if (!str) return '';
        return str.charAt(0).toUpperCase() + str.slice(1);
    }
};
